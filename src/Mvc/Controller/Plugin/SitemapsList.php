<?php declare(strict_types=1);

namespace Sitemaps\Mvc\Controller\Plugin;

use Laminas\Mvc\Controller\Plugin\AbstractPlugin;
use Omeka\Api\Manager as ApiManager;
use Omeka\Api\Representation\SiteRepresentation;

/**
 * List the paginated sitemaps of a site, with their last modification date.
 *
 * The numbering follows the one of the sitemaps of the site: pages first, then
 * item sets, then items.
 */
class SitemapsList extends AbstractPlugin
{
    /**
     * @var \Omeka\Api\Manager
     */
    protected $api;

    public function __construct(ApiManager $api)
    {
        $this->api = $api;
    }

    /**
     * @return array List of arrays with keys "url" and "lastmod".
     */
    public function __invoke(SiteRepresentation $site, int $maxEntries): array
    {
        $maxEntries = max(1, $maxEntries);
        $baseUrl = $site->siteUrl(null, true);
        $sitemaps = [];
        $number = 0;
        foreach (['site_pages', 'item_sets', 'items'] as $resourceName) {
            $query = [
                'site_id' => $site->id(),
                'sort_by' => 'modified',
                'sort_order' => 'desc',
                'limit' => 1,
            ];
            $total = $this->api->search($resourceName, $query)->getTotalResults();
            for ($offset = 0; $offset < $total; $offset += $maxEntries) {
                // The first resource of each sitemap is the last modified one.
                $resources = $this->api->search($resourceName, ['offset' => $offset] + $query)->getContent();
                $sitemaps[] = [
                    'url' => $baseUrl . '/sitemap-' . ++$number . '.xml',
                    'lastmod' => $this->lastmod($resources ? $resources[0] : null),
                ];
            }
        }
        return $sitemaps;
    }

    protected function lastmod($resource): string
    {
        $date = $resource ? ($resource->modified() ?? $resource->created()) : null;
        return ($date ?? new \DateTime())->format('Y-m-d');
    }
}
