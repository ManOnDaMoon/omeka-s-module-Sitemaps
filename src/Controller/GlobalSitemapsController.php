<?php declare(strict_types=1);

namespace Sitemaps\Controller;

use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\View\Model\ViewModel;
use Sitemaps\Stdlib\GlobalSitemap;

/**
 * Global sitemap at the root of Omeka, for all the sites.
 *
 * The urls are listed by the module itself, so the resources shared by several
 * sites are listed according to the setting, and the translations are linked.
 */
class GlobalSitemapsController extends AbstractActionController
{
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
        if (!$this->settings()->get('sitemaps_enable_global', '1')) {
            return $this->notFoundAction();
        }

        $sitemaps = [];
        $number = 0;
        foreach ($this->parts() as $section => $count) {
            $lastmod = $this->globalSitemap->lastModified($section);
            for ($i = 0; $i < $count; $i++) {
                $sitemaps[] = [
                    'url' => $this->url()->fromRoute('sitemaps-global', ['sitemap-page' => ++$number], ['force_canonical' => true]),
                    'lastmod' => $lastmod,
                ];
            }
        }

        return $this->xml(new ViewModel(['sitemaps' => $sitemaps]), 'site/sitemap-index');
    }

    public function sitemapAction()
    {
        if (!$this->settings()->get('sitemaps_enable_global', '1')) {
            return $this->notFoundAction();
        }

        $number = (int) $this->params('sitemap-page');
        if (!$number) {
            return $this->redirect()->toRoute('sitemaps-global-index');
        }

        $maxEntries = $this->globalSitemap->maxEntries();
        foreach ($this->parts() as $section => $count) {
            if ($number <= $count) {
                $entries = $this->globalSitemap->entries($section, ($number - 1) * $maxEntries, $maxEntries);
                return $this->xml(new ViewModel(['entries' => $entries]), 'sitemaps/global-sitemap');
            }
            $number -= $count;
        }
        return $this->notFoundAction();
    }

    /**
     * Get the number of sitemaps by section.
     */
    protected function parts(): array
    {
        $maxEntries = $this->globalSitemap->maxEntries();
        $parts = [];
        foreach (GlobalSitemap::SECTIONS as $section) {
            $parts[$section] = (int) ceil($this->globalSitemap->count($section) / $maxEntries);
        }
        return $parts;
    }

    protected function xml(ViewModel $view, string $template): ViewModel
    {
        $this->getResponse()->getHeaders()->addHeaderLine('Content-Type', 'application/xml');
        return $view
            ->setTemplate($template)
            ->setTerminal(true);
    }
}
