<?php declare(strict_types=1);

namespace Sitemaps\Controller;

use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\View\Model\ViewModel;

/**
 * Global sitemap at the root of Omeka, listing the sitemaps of the sites.
 *
 * A sitemap index cannot list other sitemap indexes, so the paginated sitemaps
 * of the sites with an index are listed directly.
 */
class GlobalSitemapsController extends AbstractActionController
{
    /**
     * Redirect /sitemap.xml to /sitemapindex.xml, like the sites with an index.
     */
    public function sitemapAction()
    {
        if (!$this->settings()->get('sitemaps_enable_global', '1')) {
            return $this->notFoundAction();
        }
        return $this->redirect()->toRoute('sitemaps-global-index');
    }

    public function indexAction()
    {
        if (!$this->settings()->get('sitemaps_enable_global', '1')) {
            return $this->notFoundAction();
        }

        $siteSettings = $this->siteSettings();
        $sitemaps = [];
        // The api returns only the sites visible by the visitor.
        foreach ($this->api()->search('sites', ['sort_by' => 'id'])->getContent() as $site) {
            if (!$siteSettings->get('sitemaps_enablesitemap', false, $site->id())) {
                continue;
            }
            if ($siteSettings->get('sitemaps_enableindex', false, $site->id())) {
                $maxEntries = (int) $siteSettings->get('sitemaps_maxentries', 500, $site->id());
                $sitemaps = array_merge($sitemaps, $this->sitemapsList($site, $maxEntries));
            } else {
                $sitemaps[] = [
                    'url' => $site->siteUrl(null, true) . '/sitemap.xml',
                    'lastmod' => $this->lastModified($site->id()),
                ];
            }
        }

        $view = new ViewModel(['sitemaps' => $sitemaps]);
        $view
            ->setTemplate('site/sitemap-index')
            ->setTerminal(true);
        $this->getResponse()->getHeaders()->addHeaderLine('Content-Type', 'application/xml');
        return $view;
    }

    /**
     * Get the last modification date of the items, item sets and pages of a
     * site.
     */
    protected function lastModified(int $siteId): string
    {
        $latest = null;
        $query = [
            'site_id' => $siteId,
            'sort_by' => 'modified',
            'sort_order' => 'desc',
            'limit' => 1,
        ];
        foreach (['items', 'item_sets', 'site_pages'] as $resourceName) {
            $resources = $this->api()->search($resourceName, $query)->getContent();
            $modified = $resources ? ($resources[0]->modified() ?? $resources[0]->created()) : null;
            if ($modified && ($latest === null || $modified > $latest)) {
                $latest = $modified;
            }
        }
        return ($latest ?? new \DateTime())->format('Y-m-d');
    }
}
