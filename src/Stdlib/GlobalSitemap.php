<?php declare(strict_types=1);

namespace Sitemaps\Stdlib;

use Doctrine\DBAL\Connection;
use Omeka\Module\Manager as ModuleManager;
use Omeka\Settings\Settings;
use Omeka\Settings\SiteSettings;

/**
 * Entries of the global sitemap, with the preferred site of shared resources.
 *
 * The sites are ordered by the setting, then the default site, then their id. A
 * resource shared by several sites has its preferred url in the first site that
 * contains it. The sites grouped as translations by the module
 * Internationalisation are a unit: the resource is listed in each of them,
 * linked with hreflang.
 */
class GlobalSitemap
{
    const MODE_FIRST = 'first';
    const MODE_ALIAS = 'alias';
    const MODE_ALL = 'all';

    const SECTIONS = ['site_pages', 'item_sets', 'items'];

    /**
     * Lifetime of the counts and dates kept in the cache, in seconds.
     *
     * The cache is cleared too when a resource or a page is saved.
     */
    const CACHE_LIFETIME = 3600;

    /**
     * @var \Doctrine\DBAL\Connection
     */
    protected $connection;

    /**
     * @var \Omeka\Module\Manager
     */
    protected $moduleManager;

    /**
     * @var \Omeka\Settings\Settings
     */
    protected $settings;

    /**
     * @var \Omeka\Settings\SiteSettings
     */
    protected $siteSettings;

    public function __construct(
        Connection $connection,
        ModuleManager $moduleManager,
        Settings $settings,
        SiteSettings $siteSettings
    ) {
        $this->connection = $connection;
        $this->moduleManager = $moduleManager;
        $this->settings = $settings;
        $this->siteSettings = $siteSettings;
    }

    /**
     * Get the mode of the resources shared by several sites.
     *
     * Without global sitemap, for example when each site has its own domain,
     * each site lists all its resources and keeps its canonical urls.
     */
    public function mode(): string
    {
        if (!$this->settings->get('sitemaps_enable_global', '1')) {
            return self::MODE_ALL;
        }
        $mode = (string) $this->settings->get('sitemaps_duplicates', self::MODE_FIRST);
        return in_array($mode, [self::MODE_FIRST, self::MODE_ALIAS, self::MODE_ALL], true)
            ? $mode
            : self::MODE_FIRST;
    }

    /**
     * Get the number of resources by file, so a file has 50000 urls at most.
     *
     * A resource has one url by site of its group of translations, or one url
     * by site when all the urls are listed.
     *
     * @param int|null $wanted The number set by the admin, else the one of the
     * global sitemap.
     */
    public function maxEntries(?int $wanted = null): int
    {
        $urlsByResource = 1;
        $sites = $this->sites();
        if ($this->mode() === self::MODE_ALL) {
            $urlsByResource = count($sites);
        } elseif ($sites) {
            $urlsByResource = max(array_count_values(array_column($sites, 'group')));
        }
        $max = intdiv(50000, max(1, $urlsByResource));
        $wanted ??= (int) $this->settings->get('sitemaps_max_entries_global', 1000);
        return min($max, max(1, $wanted));
    }

    /**
     * Get the public sites with an enabled sitemap, ordered by priority.
     *
     * @return array Site data by id, with keys "id", "slug", "locale", "group".
     */
    public function sites(): array
    {
        $sites = $this->connection
            ->executeQuery('SELECT id, slug FROM site WHERE is_public = 1 ORDER BY id')
            ->fetchAllKeyValue();
        $sites = array_filter(
            $sites,
            fn ($id) => !$this->siteSettings->get('sitemaps_disable', false, (int) $id),
            ARRAY_FILTER_USE_KEY
        );

        $order = $this->siteSlugsOrder();
        $defaultSite = (int) $this->settings->get('default_site');
        uksort($sites, function ($a, $b) use ($sites, $order, $defaultSite) {
            $pa = $order[$sites[$a]] ?? ($a === $defaultSite ? PHP_INT_MAX - 1 : PHP_INT_MAX);
            $pb = $order[$sites[$b]] ?? ($b === $defaultSite ? PHP_INT_MAX - 1 : PHP_INT_MAX);
            return $pa <=> $pb ?: $a <=> $b;
        });

        $groups = $this->siteGroups();
        $defaultLocale = (string) $this->settings->get('locale');
        $result = [];
        foreach ($sites as $id => $slug) {
            $group = $groups[$slug] ?? [$slug];
            sort($group);
            $result[(int) $id] = [
                'id' => (int) $id,
                'slug' => $slug,
                'locale' => strtr((string) ($this->siteSettings->get('locale', null, (int) $id) ?: $defaultLocale), '_', '-'),
                'group' => implode(' ', $group),
            ];
        }
        return $result;
    }

    /**
     * Count the resources of a section in the sites, or listed in a site.
     */
    public function count(string $section, ?int $siteId = null): int
    {
        return $this->stats($section, $siteId)['count'];
    }

    /**
     * Get the last modification date of the resources of a section.
     */
    public function lastModified(string $section, ?int $siteId = null): ?string
    {
        $modified = $this->stats($section, $siteId)['modified'];
        return $modified ? substr($modified, 0, 10) : null;
    }

    /**
     * Get the time of the last change of sections, for the http cache.
     *
     * A change of the settings changes the urls without changing the
     * resources, so the time of the change of the settings is included.
     */
    public function lastChange(array $sections, ?int $siteId = null): int
    {
        $times = [$this->cache()['settings_time']];
        foreach ($sections as $section) {
            $modified = $this->stats($section, $siteId)['modified'];
            $times[] = $modified ? (int) strtotime($modified) : 0;
        }
        return max($times);
    }

    public function clearCache(): void
    {
        $this->settings->delete('sitemaps_cache');
    }

    /**
     * Get the count and the last modification date of a section, from cache.
     *
     * The counts are slow on a big base and each sitemap needs them.
     */
    protected function stats(string $section, ?int $siteId): array
    {
        $cache = $this->cache();
        $key = $section . ':' . (int) $siteId;
        if (isset($cache['stats'][$key])) {
            return $cache['stats'][$key];
        }

        $stats = ['count' => 0, 'modified' => null];
        $sites = $this->sitesFor($siteId);
        if ($sites) {
            $column = $section === 'site_pages' ? 'r' : 'res';
            [$sql, $params, $types] = $this->sectionQuery($section, "COUNT(*), MAX(COALESCE($column.modified, $column.created))", $sites, $siteId);
            [$count, $modified] = $this->connection->executeQuery($sql, $params, $types)->fetchNumeric();
            $stats = ['count' => (int) $count, 'modified' => $modified ?: null];
        }

        $cache['stats'][$key] = $stats;
        $this->settings->set('sitemaps_cache', $cache);
        return $stats;
    }

    /**
     * Get the cache, renewed when it is outdated or when the settings change.
     */
    protected function cache(): array
    {
        $signature = md5(json_encode([$this->mode(), $this->sites()]));
        $cache = $this->settings->get('sitemaps_cache');
        if (!is_array($cache)
            || ($cache['created'] ?? 0) < time() - self::CACHE_LIFETIME
            || ($cache['signature'] ?? null) !== $signature
        ) {
            $cache = [
                'created' => time(),
                'signature' => $signature,
                // The time of the change of the settings is kept on renewal.
                'settings_time' => is_array($cache) && ($cache['signature'] ?? null) === $signature
                    ? (int) ($cache['settings_time'] ?? time())
                    : time(),
                'stats' => [],
            ];
            $this->settings->set('sitemaps_cache', $cache);
        }
        return $cache;
    }

    /**
     * Get the entries of a part of a section.
     *
     * @return array List of entries with keys "route", "params", "lastmod",
     * "alternates" (list of hreflang and route params) and "aliases" (list of
     * route params).
     *
     * @param int|null $siteId Only the entries listed in this site, so the
     * sitemap of a site and the global one list the same urls.
     */
    public function entries(string $section, int $offset, int $limit, ?int $siteId = null): array
    {
        $sites = $this->sitesFor($siteId);
        if (!$sites) {
            return [];
        }
        return $section === 'site_pages'
            ? $this->pageEntries($sites, $offset, $limit, $siteId)
            : $this->resourceEntries($sites, $section, $offset, $limit, $siteId);
    }

    /**
     * Get the preferred site of a resource for the current site.
     *
     * @return string|null The slug of the site of the canonical url, or null
     * when the current url is the canonical one.
     */
    public function canonicalSite(int $resourceId, string $resourceName, string $currentSlug): ?string
    {
        if ($this->mode() === self::MODE_ALL) {
            return null;
        }
        $sites = $this->sites();
        $siteIds = $this->resourceSites($sites, $resourceName, [$resourceId])[$resourceId] ?? [];
        if (!$siteIds) {
            return null;
        }
        $first = $sites[reset($siteIds)];
        foreach ($siteIds as $siteId) {
            if ($sites[$siteId]['group'] === $first['group'] && $sites[$siteId]['slug'] === $currentSlug) {
                return null;
            }
        }
        return $first['slug'];
    }

    protected function pageEntries(array $sites, int $offset, int $limit, ?int $siteId): array
    {
        [$sql, $params, $types] = $this->sectionQuery('site_pages', 'r.id, r.slug, r.site_id, COALESCE(r.modified, r.created) AS lastmod', $sites, $siteId);
        $sql .= ' ORDER BY r.id LIMIT ' . $limit . ' OFFSET ' . $offset;
        $pages = $this->connection->executeQuery($sql, $params, $types)->fetchAllAssociativeIndexed();

        $relations = $this->pageRelations(array_keys($pages));
        $entries = [];
        foreach ($pages as $id => $page) {
            $site = $sites[(int) $page['site_id']];
            $params = ['site-slug' => $site['slug'], 'page-slug' => $page['slug']];
            $alternates = [];
            foreach ($relations[$id] ?? [] as $related) {
                $relatedSite = $sites[(int) $related['site_id']] ?? null;
                if ($relatedSite && $relatedSite['group'] === $site['group'] && $relatedSite['id'] !== $site['id']) {
                    $alternates[$relatedSite['locale']] = ['site-slug' => $relatedSite['slug'], 'page-slug' => $related['slug']];
                }
            }
            if ($alternates) {
                $alternates = [$site['locale'] => $params] + $alternates;
            }
            $entries[] = [
                'route' => 'site/page',
                'params' => $params,
                'lastmod' => substr((string) $page['lastmod'], 0, 10),
                'alternates' => $alternates,
                'aliases' => [],
            ];
        }
        return $entries;
    }

    protected function resourceEntries(array $sites, string $section, int $offset, int $limit, ?int $siteId): array
    {
        [$sql, $params, $types] = $this->sectionQuery($section, 'res.id, COALESCE(res.modified, res.created) AS lastmod', $sites, $siteId);
        $sql .= ' ORDER BY res.id LIMIT ' . $limit . ' OFFSET ' . $offset;
        $resources = $this->connection->executeQuery($sql, $params, $types)->fetchAllKeyValue();

        if ($section === 'items') {
            $route = 'site/resource-id';
            $routeParams = fn ($slug, $id) => ['site-slug' => $slug, 'controller' => 'item', 'id' => $id];
        } else {
            $route = 'site/item-set';
            $routeParams = fn ($slug, $id) => ['site-slug' => $slug, 'item-set-id' => $id];
        }

        $mode = $this->mode();
        $entries = [];
        foreach ($this->resourceSites($sites, $section, array_keys($resources)) as $id => $siteIds) {
            if ($mode === self::MODE_ALL) {
                $listed = $siteIds;
                $aliases = [];
            } else {
                $group = $sites[reset($siteIds)]['group'];
                $listed = array_filter($siteIds, fn ($siteId) => $sites[$siteId]['group'] === $group);
                $aliases = $mode === self::MODE_ALIAS
                    ? array_map(fn ($siteId) => $routeParams($sites[$siteId]['slug'], $id), array_values(array_diff($siteIds, $listed)))
                    : [];
            }
            foreach ($listed as $listedId) {
                if ($siteId && $listedId !== $siteId) {
                    continue;
                }
                $site = $sites[$listedId];
                $alternates = [];
                foreach ($siteIds as $otherId) {
                    if ($sites[$otherId]['group'] === $site['group']) {
                        $alternates[$sites[$otherId]['locale']] = $routeParams($sites[$otherId]['slug'], $id);
                    }
                }
                $entries[] = [
                    'route' => $route,
                    'params' => $routeParams($site['slug'], $id),
                    'lastmod' => substr((string) $resources[$id], 0, 10),
                    'alternates' => count($alternates) > 1 ? $alternates : [],
                    'aliases' => $aliases,
                ];
            }
        }
        return $entries;
    }

    /**
     * Get the query of the public resources of a section in the sites.
     *
     * For a site, the resources are the ones listed in it: the ones that are
     * not in a site of another group with a higher priority.
     */
    protected function sectionQuery(string $section, string $select, array $sites, ?int $siteId = null): array
    {
        $params = ['site_ids' => $siteId ? [$siteId] : array_keys($sites)];
        $types = ['site_ids' => Connection::PARAM_INT_ARRAY];
        if ($section === 'site_pages') {
            return ["SELECT $select FROM site_page r WHERE r.is_public = 1 AND r.site_id IN (:site_ids)", $params, $types];
        }
        [$table, $column] = $this->resourceSiteTable($section);
        $sql = <<<SQL
            SELECT $select
            FROM resource res
            WHERE res.is_public = 1
                AND res.resource_type = :resource_type
                AND EXISTS (SELECT 1 FROM $table rs WHERE rs.$column = res.id AND rs.site_id IN (:site_ids))
            SQL;
        $params['resource_type'] = $section === 'items' ? \Omeka\Entity\Item::class : \Omeka\Entity\ItemSet::class;
        if ($siteId && $this->mode() !== self::MODE_ALL) {
            $higherIds = [];
            foreach ($sites as $id => $site) {
                if ($id === $siteId) {
                    break;
                }
                if ($site['group'] !== $sites[$siteId]['group']) {
                    $higherIds[] = $id;
                }
            }
            if ($higherIds) {
                $sql .= "\n    AND NOT EXISTS (SELECT 1 FROM $table hs WHERE hs.$column = res.id AND hs.site_id IN (:higher_ids))";
                $params['higher_ids'] = $higherIds;
                $types['higher_ids'] = Connection::PARAM_INT_ARRAY;
            }
        }
        return [$sql, $params, $types];
    }

    /**
     * Get the sites, with a site whose sitemap is requested, even private.
     */
    protected function sitesFor(?int $siteId): array
    {
        $sites = $this->sites();
        if (!$siteId || isset($sites[$siteId])) {
            return $sites;
        }
        $slug = $this->connection->fetchOne('SELECT slug FROM site WHERE id = ?', [$siteId]);
        if ($slug === false) {
            return [];
        }
        $sites[$siteId] = [
            'id' => $siteId,
            'slug' => $slug,
            'locale' => strtr((string) ($this->siteSettings->get('locale', null, $siteId) ?: $this->settings->get('locale')), '_', '-'),
            'group' => $slug,
        ];
        return $sites;
    }

    /**
     * Get the sites of resources, ordered by priority.
     *
     * @return array List of site ids by resource id.
     */
    protected function resourceSites(array $sites, string $section, array $resourceIds): array
    {
        if (!$resourceIds || !$sites) {
            return [];
        }
        [$table, $column] = $this->resourceSiteTable($section);
        $rows = $this->connection->executeQuery(
            "SELECT $column, site_id FROM $table WHERE $column IN (:ids) AND site_id IN (:site_ids)",
            ['ids' => array_map('intval', $resourceIds), 'site_ids' => array_keys($sites)],
            ['ids' => Connection::PARAM_INT_ARRAY, 'site_ids' => Connection::PARAM_INT_ARRAY]
        )->fetchAllNumeric();
        $result = array_fill_keys(array_map('intval', $resourceIds), []);
        foreach ($rows as [$resourceId, $siteId]) {
            $result[(int) $resourceId][] = (int) $siteId;
        }
        $priority = array_flip(array_keys($sites));
        foreach ($result as &$siteIds) {
            usort($siteIds, fn ($a, $b) => $priority[$a] <=> $priority[$b]);
        }
        unset($siteIds);
        return array_filter($result);
    }

    protected function resourceSiteTable(string $section): array
    {
        return $section === 'items'
            ? ['item_site', 'item_id']
            : ['site_item_set', 'item_set_id'];
    }

    /**
     * Get the related pages of pages, managed by the module
     * Internationalisation.
     */
    protected function pageRelations(array $pageIds): array
    {
        if (!$pageIds || !$this->isInternationalisationActive()) {
            return [];
        }
        $sql = <<<'SQL'
            SELECT r.page_id AS id, p.id AS related_id, p.slug, p.site_id
            FROM site_page_relation r
            JOIN site_page p ON p.id = r.related_page_id AND p.is_public = 1
            WHERE r.page_id IN (:ids)
            UNION
            SELECT r.related_page_id AS id, p.id AS related_id, p.slug, p.site_id
            FROM site_page_relation r
            JOIN site_page p ON p.id = r.page_id AND p.is_public = 1
            WHERE r.related_page_id IN (:ids)
            SQL;
        $relations = [];
        foreach ($this->connection->executeQuery($sql, ['ids' => $pageIds], ['ids' => Connection::PARAM_INT_ARRAY])->fetchAllAssociative() as $row) {
            $relations[(int) $row['id']][(int) $row['related_id']] = $row;
        }
        return $relations;
    }

    /**
     * Get the groups of sites by language of the module Internationalisation.
     */
    protected function siteGroups(): array
    {
        return $this->isInternationalisationActive()
            ? (array) $this->settings->get('internationalisation_site_groups', [])
            : [];
    }

    protected function isInternationalisationActive(): bool
    {
        $module = $this->moduleManager->getModule('Internationalisation');
        return $module && $module->getState() === ModuleManager::STATE_ACTIVE;
    }

    /**
     * @return array Position by slug.
     */
    protected function siteSlugsOrder(): array
    {
        $order = $this->settings->get('sitemaps_sites_order', []);
        if (is_string($order)) {
            $order = preg_split('~[\s,]+~', $order, -1, PREG_SPLIT_NO_EMPTY);
        }
        return array_flip(array_values(array_unique((array) $order)));
    }
}
