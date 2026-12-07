<?php declare(strict_types=1);

namespace Sitemaps\Controller\Site;

use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\View\Model\ViewModel;
use Omeka\Api\Representation\SiteRepresentation;
use Sitemaps\Controller\TraitXmlResponse;
use Sitemaps\Stdlib\GlobalSitemap;

/**
 * Sitemap of a site, with the same urls than the global sitemap for this site.
 *
 * When the site has more entries than a sitemap, the sitemap is an index of
 * paginated sitemaps.
 */
class SitemapsController extends AbstractActionController
{
    use TraitXmlResponse;

    /**
     * @var \Sitemaps\Stdlib\GlobalSitemap
     */
    protected $globalSitemap;

    public function __construct(GlobalSitemap $globalSitemap)
    {
        $this->globalSitemap = $globalSitemap;
    }

    public function indexAction()
    {
        $site = $this->currentSite();
        if ($this->siteSettings()->get('sitemaps_disable', false)) {
            return $this->notFoundAction();
        }

        $parts = $this->parts($site);
        if (array_sum($parts) <= 1) {
            return $this->redirect()->toRoute('site/sitemap', ['site-slug' => $site->slug()]);
        }

        $sitemaps = [];
        $number = 0;
        foreach ($parts as $section => $count) {
            $lastmod = $this->globalSitemap->lastModified($section, $site->id());
            for ($i = 0; $i < $count; $i++) {
                $sitemaps[] = [
                    'url' => $this->url()->fromRoute('site/sitemap', ['site-slug' => $site->slug(), 'sitemap-page' => ++$number], ['force_canonical' => true]),
                    'lastmod' => $lastmod,
                ];
            }
        }

        return $this->xml(fn () => new ViewModel(['sitemaps' => $sitemaps]), 'site/sitemap-index', $this->globalSitemap->lastChange(GlobalSitemap::SECTIONS, $site->id()));
    }

    public function sitemapAction()
    {
        $site = $this->currentSite();
        if ($this->siteSettings()->get('sitemaps_disable', false)) {
            return $this->notFoundAction();
        }

        $number = (int) $this->params('sitemap-page');
        $parts = $this->parts($site);
        $hasIndex = array_sum($parts) > 1;
        if ($hasIndex && !$number) {
            return $this->redirect()->toRoute('site/sitemapindex', ['site-slug' => $site->slug()]);
        }

        $maxEntries = $this->maxEntries();
        if (!$hasIndex) {
            if ($number) {
                return $this->notFoundAction();
            }
            return $this->xml(function () use ($maxEntries, $site) {
                $entries = [];
                foreach (GlobalSitemap::SECTIONS as $section) {
                    $entries = array_merge($entries, $this->globalSitemap->entries($section, 0, $maxEntries, $site->id()));
                }
                return new ViewModel(['entries' => $entries]);
            }, 'sitemaps/global-sitemap', $this->globalSitemap->lastChange(GlobalSitemap::SECTIONS, $site->id()));
        }

        foreach ($parts as $section => $count) {
            if ($number <= $count) {
                return $this->xml(
                    fn () => new ViewModel(['entries' => $this->globalSitemap->entries($section, ($number - 1) * $maxEntries, $maxEntries, $site->id())]),
                    'sitemaps/global-sitemap',
                    $this->globalSitemap->lastChange([$section], $site->id())
                );
            }
            $number -= $count;
        }
        return $this->notFoundAction();
    }

    protected function maxEntries(): int
    {
        return $this->globalSitemap->maxEntries((int) $this->siteSettings()->get('sitemaps_max_entries', 500));
    }

    /**
     * Get the number of sitemaps by section, or one when the site is small.
     */
    protected function parts(SiteRepresentation $site): array
    {
        $maxEntries = $this->maxEntries();
        $counts = [];
        foreach (GlobalSitemap::SECTIONS as $section) {
            $counts[$section] = $this->globalSitemap->count($section, $site->id());
        }
        if (array_sum($counts) <= $maxEntries) {
            return ['all' => 1];
        }
        return array_map(fn ($count) => (int) ceil($count / $maxEntries), $counts);
    }
}
