<?php

namespace Sitemaps\Controller\Site;

use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\View\Model\ViewModel;
use Laminas\View\Renderer\PhpRenderer;
use Laminas\Http\Headers;
use Omeka\Api\Representation\SiteRepresentation;

class SitemapsController extends AbstractActionController
{
    protected $viewRenderer;

    public function __construct(PhpRenderer $viewRenderer)
    {
        $this->viewRenderer = $viewRenderer;
    }

    public function indexAction()
    {
        $site = $this->currentSite();

        $siteSettings = $this->siteSettings();
        $siteSettings->setTargetId($site->id());

        $hasSitemap = !$siteSettings->get('sitemaps_disable', false);
        if (!$hasSitemap) { // Sitemap disabled for this site
            $this->response->setStatusCode(404);
            return;
        }

        $hasIndex = $this->hasIndex($site, (int) $siteSettings->get('sitemaps_max_entries', 500));
        if (!$hasIndex) {
            // Redirect to sitemap action
            return $this->redirect()->toRoute('site/sitemap', ['site-slug' => $site->slug()]);
        }

        $sitemaps = $this->sitemapsList($site, (int) $siteSettings->get('sitemaps_max_entries', 500));

        /** @var \Laminas\View\Model\ViewModel $view */
        $view = new ViewModel();
        $view->setTemplate('site/sitemap-index');
        $view->setVariable('sitemaps', $sitemaps);
        $view->setTerminal(true);

        /** @var \Laminas\Http\Headers $headers */
        $headers = $this->response->getHeaders();
        $headers->addHeaderLine('Content-Type','application/xml');
        
        return $view;
    }

    public function sitemapAction()
    {
        $site = $this->currentSite();

        $sitemapPage = (int) $this->params('sitemap-page');

        $siteSettings = $this->siteSettings();
        $siteSettings->setTargetId($site->id());
        $hasSitemap = !$siteSettings->get('sitemaps_disable', false);
        if (!$hasSitemap) { // Sitemap disabled for this site
            $this->response->setStatusCode(404);
            return;
        }

        $hasIndex = $this->hasIndex($site, (int) $siteSettings->get('sitemaps_max_entries', 500));

        if ($hasIndex && !$sitemapPage) {
            // Requesting sitemap.xml in a context of indexed sitemap without page parameter - Redirect to sitemapindex.xml
            return $this->redirect()->toRoute('site/sitemapindex', ['site-slug' => $site->slug()]);
        }
        if (!$hasIndex && $sitemapPage) {
            // Requesting a page in a context of unindexed sitemap
            $this->response->setStatusCode(404);
            return;
        }

        /** @var \Laminas\View\Model\ViewModel $view */
        $view = new ViewModel();
        $view->setTemplate('site/sitemap');
        $view->setVariable('site', $site);
        $view->setTerminal(true);
        $entries = [];

        if (!$hasIndex) {
            // Simple Sitemap file with all content - Faster to run

            $pages = $site->pages();

            $query = ['site_id' => $site->id()];
            $response = $this->api()->search('items', $query);
            $items = $response->getContent();

            $query = ['site_id' => $site->id()];
            $response = $this->api()->search('item_sets', $query);
            $response->getTotalResults();
            $itemsets = $response->getContent();

            $entries = array_merge($pages, $items, $itemsets);           
            
            $view->setVariable('entries', $entries);
            
            /** @var \Laminas\Http\Headers $headers */
            $headers = $this->response->getHeaders();
            $headers->addHeaderLine('Content-Type','application/xml');
            
            return $view; 
            
        } else {
            $maxEntries = (int) $siteSettings->get('sitemaps_max_entries', 500);

            // Fetch pages count and last mod date
            $query = [
                'site_id' => $site->id(),
                'sort_by' => 'modified',
                'sort_order' => 'desc',
                'limit' => 0,
            ];
            $response = $this->api()->search('site_pages', $query);
            $pagesCount = $response->getTotalResults();
            $pagesSitemapsCount = intdiv($pagesCount, $maxEntries) + (($pagesCount % $maxEntries) > 0 ? 1 : 0);

            // If $sitemapPage <= this count, return the page! Else continue
            if ($sitemapPage <= $pagesSitemapsCount) {
                $query = [
                    'site_id' => $site->id(),
                    'sort_by' => 'modified',
                    'sort_order' => 'desc',
                    'limit' => $maxEntries,
                    'offset' => (($sitemapPage - 1) * $maxEntries),
                ];
                $response = $this->api()->search('site_pages', $query);
                $entries = $response->getContent();
                $view->setVariable('entries', $entries);
                
                /** @var \Laminas\Http\Headers $headers */
                $headers = $this->response->getHeaders();
                $headers->addHeaderLine('Content-Type','application/xml');
                
                return $view;
            }

            $query = [
                'site_id' => $site->id(),
                'sort_by' => 'modified',
                'sort_order' => 'desc',
                'limit' => 0,
            ];
            $response = $this->api()->search('item_sets', $query);
            $itemsetsCount = $response->getTotalResults();
            $itemsetsSitemapsCount = intdiv($itemsetsCount, $maxEntries) + (($itemsetsCount % $maxEntries) > 0 ? 1 : 0);

            // If $sitemapPage <= this count, return the page! Else continue
            if ($sitemapPage <= $pagesSitemapsCount + $itemsetsSitemapsCount) {
                $query = [
                    'site_id' => $site->id(),
                    'sort_by' => 'modified',
                    'sort_order' => 'desc',
                    'limit' => $maxEntries,
                    'offset' => (($sitemapPage - $pagesSitemapsCount - 1) * $maxEntries),
                ];
                $response = $this->api()->search('item_sets', $query);
                $entries = $response->getContent();
                $view->setVariable('entries', $entries);
                
                /** @var \Laminas\Http\Headers $headers */
                $headers = $this->response->getHeaders();
                $headers->addHeaderLine('Content-Type','application/xml');
                
                return $view;
            }

            $query = [
                'site_id' => $site->id(),
                'limit' => 1,
                'sort_by' => 'modified',
                'sort_order' => 'desc',
            ];
            $response = $this->api()->search('items', $query);
            $itemsCount = $response->getTotalResults();
            $itemsSitemapsCount = intdiv($itemsCount, $maxEntries) + (($itemsCount % $maxEntries) > 0 ? 1 : 0);

            // If $sitemapPage <= this count, return the page! Else continue
            if ($sitemapPage <= $pagesSitemapsCount + $itemsetsSitemapsCount + $itemsSitemapsCount) {
                $query = [
                    'site_id' => $site->id(),
                    'sort_by' => 'modified',
                    'sort_order' => 'desc',
                    'limit' => $maxEntries,
                    'offset' => (($sitemapPage - $pagesSitemapsCount - $itemsetsSitemapsCount - 1) * $maxEntries),
                ];
                $response = $this->api()->search('items', $query);
                $entries = $response->getContent();
                $view->setVariable('entries', $entries);
                
                /** @var \Laminas\Http\Headers $headers */
                $headers = $this->response->getHeaders();
                $headers->addHeaderLine('Content-Type','application/xml');
                
                return $view;
            }

            if (count($entries) == 0) {
                // Requesting a non existing page
                $this->response->setStatusCode(404);
                return;
            }
        }
    }

    /**
     * Check if the site has more entries than a single sitemap may contain.
     */
    protected function hasIndex(SiteRepresentation $site, int $maxEntries): bool
    {
        $total = 0;
        foreach (['site_pages', 'item_sets', 'items'] as $resourceName) {
            $total += $this->api()->search($resourceName, ['site_id' => $site->id(), 'limit' => 0])->getTotalResults();
        }
        return $total > max(1, $maxEntries);
    }
}
