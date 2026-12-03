<?php declare(strict_types=1);

namespace SitemapsTest\Controller;

use CommonTest\AbstractHttpControllerTestCase;

class GlobalSitemapsControllerTest extends AbstractHttpControllerTestCase
{
    const SETTINGS = [
        'sitemaps_enable_global',
        'sitemaps_duplicates',
        'sitemaps_sites_order',
        'sitemaps_global_maxentries',
        'internationalisation_site_groups',
    ];

    protected array $siteIds = [];

    protected array $itemIds = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    public function tearDown(): void
    {
        $this->loginAsAdmin();
        foreach ($this->itemIds as $itemId) {
            $this->api()->delete('items', $itemId);
        }
        foreach ($this->siteIds as $siteId) {
            $this->api()->delete('sites', $siteId);
        }
        $settings = $this->settings();
        foreach (self::SETTINGS as $name) {
            $settings->delete($name);
        }
        parent::tearDown();
    }

    public function testEnabledByDefault(): void
    {
        $this->dispatchUnauthenticated('/sitemapindex.xml');
        $this->assertResponseStatusCode(200);
    }

    public function testDisabled(): void
    {
        $this->settings()->set('sitemaps_enable_global', '0');
        $this->dispatchUnauthenticated('/sitemapindex.xml');
        $this->assertResponseStatusCode(404);
        $this->dispatchUnauthenticated('/sitemap.xml');
        $this->assertResponseStatusCode(404);
        $this->dispatchUnauthenticated('/sitemap-1.xml');
        $this->assertResponseStatusCode(404);
    }

    public function testUpgradeEnablesGlobalSitemap(): void
    {
        $services = $this->getApplication()->getServiceManager();
        $settings = $this->settings();
        $this->createSite('sitemaps-main', true, true);
        $settings->set('sitemaps_enable_global', '0');
        $settings->set('sitemaps_duplicates', 'all');
        (new \Sitemaps\Module())->upgrade('1.2', '1.3', $services);
        $this->assertSame('1', $settings->get('sitemaps_enable_global'));
        $this->assertSame('first', $settings->get('sitemaps_duplicates'));
        $this->assertSame(['sitemaps-main'], $settings->get('sitemaps_sites_order'));

        // A later upgrade keeps the choice.
        $settings->set('sitemaps_enable_global', '0');
        (new \Sitemaps\Module())->upgrade('1.3', '1.4', $services);
        $this->assertSame('0', $settings->get('sitemaps_enable_global'));
    }

    public function testSitemapRedirectsToIndex(): void
    {
        $this->dispatchUnauthenticated('/sitemap.xml');
        $this->assertResponseStatusCode(302);
        $this->assertRedirectRegex('~/sitemapindex\.xml$~');
    }

    public function testIndexListsPaginatedSitemaps(): void
    {
        $this->settings()->set('sitemaps_global_maxentries', 2);
        $siteId = $this->createSite('sitemaps-a');
        $this->createItems(3, [$siteId]);

        $this->dispatchUnauthenticated('/sitemapindex.xml');
        $this->assertResponseStatusCode(200);
        $contentType = $this->getResponse()->getHeaders()->get('Content-Type');
        $this->assertStringContainsString('application/xml', $contentType->getFieldValue());
        $xml = simplexml_load_string($this->getResponse()->getContent());
        $locs = [];
        foreach ($xml->sitemap as $sitemap) {
            $locs[] = $this->path((string) $sitemap->loc);
        }
        // Pages first (default page of the site, if any), then two of items.
        $this->assertGreaterThanOrEqual(2, count($locs));
        $this->assertSame('/sitemap-' . count($locs) . '.xml', end($locs));

        // The last sitemap is the second one of items, with one item.
        $this->assertSame([$this->itemPath('sitemaps-a', $this->itemIds[2])], array_keys($this->urls(end($locs))));
        $this->dispatchUnauthenticated('/sitemap-' . (count($locs) + 1) . '.xml');
        $this->assertResponseStatusCode(404);
    }

    public function testSharedResourceInFirstSiteOnly(): void
    {
        $main = $this->createSite('sitemaps-main', true, true);
        $sub = $this->createSite('sitemaps-sub');
        $off = $this->createSite('sitemaps-off', true, false);
        $private = $this->createSite('sitemaps-private', false);
        [$shared] = $this->createItems(1, [$sub, $main, $off, $private]);
        [$own] = $this->createItems(1, [$sub]);

        $urls = $this->allUrls();
        // The default site comes first.
        $this->assertArrayHasKey($this->itemPath('sitemaps-main', $shared), $urls);
        $this->assertArrayNotHasKey($this->itemPath('sitemaps-sub', $shared), $urls);
        $this->assertArrayHasKey($this->itemPath('sitemaps-sub', $own), $urls);
        foreach (array_keys($urls) as $url) {
            $this->assertStringNotContainsString('sitemaps-off', $url);
            $this->assertStringNotContainsString('sitemaps-private', $url);
        }
        $this->assertSame([], $urls[$this->itemPath('sitemaps-main', $shared)]);
    }

    public function testSitesOrder(): void
    {
        $main = $this->createSite('sitemaps-main', true, true);
        $sub = $this->createSite('sitemaps-sub');
        [$shared] = $this->createItems(1, [$main, $sub]);
        $this->settings()->set('sitemaps_sites_order', ['sitemaps-sub']);

        $urls = $this->allUrls();
        $this->assertArrayHasKey($this->itemPath('sitemaps-sub', $shared), $urls);
        $this->assertArrayNotHasKey($this->itemPath('sitemaps-main', $shared), $urls);
    }

    public function testAliasMode(): void
    {
        $main = $this->createSite('sitemaps-main', true, true);
        $sub = $this->createSite('sitemaps-sub');
        [$shared] = $this->createItems(1, [$main, $sub]);
        $this->settings()->set('sitemaps_duplicates', 'alias');

        $urls = $this->allUrls();
        $this->assertArrayNotHasKey($this->itemPath('sitemaps-sub', $shared), $urls);
        $this->assertSame(
            ['' => $this->itemPath('sitemaps-sub', $shared)],
            $urls[$this->itemPath('sitemaps-main', $shared)]
        );
    }

    public function testAllMode(): void
    {
        $main = $this->createSite('sitemaps-main', true, true);
        $sub = $this->createSite('sitemaps-sub');
        [$shared] = $this->createItems(1, [$main, $sub]);
        $this->settings()->set('sitemaps_duplicates', 'all');

        $urls = $this->allUrls();
        $this->assertArrayHasKey($this->itemPath('sitemaps-main', $shared), $urls);
        $this->assertArrayHasKey($this->itemPath('sitemaps-sub', $shared), $urls);
    }

    public function testTranslationsLinkedWithHreflang(): void
    {
        if (!$this->getApplication()->getServiceManager()->get('ViewHelperManager')->has('languageList')) {
            $this->markTestSkipped('Requires module Internationalisation.');
        }
        $main = $this->createSite('sitemaps-main', true, true);
        $fr = $this->createSite('sitemaps-fr', true, true, 'fr');
        $en = $this->createSite('sitemaps-en', true, true, 'en_GB');
        $this->settings()->set('internationalisation_site_groups', [
            'sitemaps-en' => ['sitemaps-en', 'sitemaps-fr'],
            'sitemaps-fr' => ['sitemaps-en', 'sitemaps-fr'],
        ]);
        $this->settings()->set('sitemaps_sites_order', ['sitemaps-fr']);
        [$shared] = $this->createItems(1, [$main, $fr, $en]);

        $urls = $this->allUrls();
        $expected = [
            'fr' => $this->itemPath('sitemaps-fr', $shared),
            'en-GB' => $this->itemPath('sitemaps-en', $shared),
        ];
        $this->assertSame($expected, $urls[$this->itemPath('sitemaps-fr', $shared)]);
        $this->assertSame($expected, $urls[$this->itemPath('sitemaps-en', $shared)]);
        $this->assertArrayNotHasKey($this->itemPath('sitemaps-main', $shared), $urls);
    }

    public function testCanonicalOfSharedResource(): void
    {
        $main = $this->createSite('sitemaps-main', true, true);
        $sub = $this->createSite('sitemaps-sub');
        [$shared] = $this->createItems(1, [$main, $sub]);

        $this->dispatchUnauthenticated($this->itemPath('sitemaps-sub', $shared));
        $this->assertResponseStatusCode(200);
        $this->assertSame([$this->itemPath('sitemaps-main', $shared)], $this->canonicals());

        // The preferred site keeps its own canonical url, if any.
        $this->dispatchUnauthenticated($this->itemPath('sitemaps-main', $shared));
        $this->assertNotContains($this->itemPath('sitemaps-sub', $shared), $this->canonicals());

        $this->settings()->set('sitemaps_duplicates', 'all');
        $this->dispatchUnauthenticated($this->itemPath('sitemaps-sub', $shared));
        $this->assertNotContains($this->itemPath('sitemaps-main', $shared), $this->canonicals());
    }

    public function testSettingsInMainSettingsForm(): void
    {
        $this->dispatch('/admin/setting');
        $this->assertResponseStatusCode(200);
        $this->assertQuery('input[type="radio"][name="sitemaps_enable_global"][value="1"][checked]');
        $this->assertQuery('input[type="radio"][name="sitemaps_duplicates"][value="first"][checked]');
        $this->assertQuery('textarea[name="sitemaps_sites_order"]');
        $this->assertQuery('input[name="sitemaps_global_maxentries"]');
    }

    protected function settings(): \Omeka\Settings\Settings
    {
        return $this->getApplication()->getServiceManager()->get('Omeka\Settings');
    }

    protected function createSite(string $slug, bool $isPublic = true, bool $enabled = true, ?string $locale = null): int
    {
        $site = $this->api()->create('sites', [
            'o:slug' => $slug,
            'o:title' => $slug,
            'o:theme' => 'default',
            'o:is_public' => $isPublic,
        ])->getContent();
        $this->siteIds[] = $site->id();
        $siteSettings = $this->getApplication()->getServiceManager()->get('Omeka\Settings\Site');
        $siteSettings->set('sitemaps_enablesitemap', $enabled, $site->id());
        if ($locale) {
            $siteSettings->set('locale', $locale, $site->id());
        }
        if ($slug === 'sitemaps-main') {
            $this->settings()->set('default_site', (string) $site->id());
        }
        return $site->id();
    }

    protected function createItems(int $count, array $siteIds): array
    {
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $ids[] = $this->itemIds[] = $this->api()->create('items', [
                'o:site' => array_map(fn ($id) => ['o:id' => $id], $siteIds),
            ])->getContent()->id();
        }
        return $ids;
    }

    protected function itemPath(string $slug, int $id): string
    {
        return '/s/' . $slug . '/item/' . $id;
    }

    /**
     * Remove the scheme and the host, that is empty in the test environment.
     */
    protected function path(string $url): string
    {
        return preg_replace('~^https?:(//[^/]*)?~', '', $url);
    }

    /**
     * Get the urls of all the global sitemaps, with their alternate links.
     *
     * @return array Alternate links by path, keyed by hreflang ("" for alias).
     */
    protected function allUrls(): array
    {
        $this->dispatchUnauthenticated('/sitemapindex.xml');
        $xml = simplexml_load_string($this->getResponse()->getContent());
        $urls = [];
        foreach ($xml->sitemap as $sitemap) {
            $urls += $this->urls($this->path((string) $sitemap->loc));
        }
        return $urls;
    }

    protected function urls(string $path): array
    {
        $this->dispatchUnauthenticated($path);
        $this->assertResponseStatusCode(200);
        $xml = simplexml_load_string($this->getResponse()->getContent());
        $this->assertNotFalse($xml);
        $urls = [];
        foreach ($xml->url as $url) {
            $links = [];
            foreach ($url->children('http://www.w3.org/1999/xhtml')->link as $link) {
                $attributes = $link->attributes();
                $links[(string) $attributes->hreflang] = $this->path((string) $attributes->href);
            }
            $urls[$this->path((string) $url->loc)] = $links;
        }
        return $urls;
    }

    protected function canonicals(): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML($this->getResponse()->getContent());
        $hrefs = [];
        foreach ($dom->getElementsByTagName('link') as $link) {
            if ($link->getAttribute('rel') === 'canonical') {
                $hrefs[] = $this->path($link->getAttribute('href'));
            }
        }
        return $hrefs;
    }
}
