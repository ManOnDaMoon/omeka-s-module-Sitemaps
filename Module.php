<?php
namespace Sitemaps;

use Omeka\Module\AbstractModule;
use Laminas\EventManager\SharedEventManagerInterface;
use Laminas\EventManager\EventInterface;
use Laminas\ServiceManager\ServiceLocatorInterface;
use Laminas\Mvc\MvcEvent;
use Omeka\Permissions\Acl;

class Module extends AbstractModule
{
    /**
     * Include the configuration array containing the sitelogin controller, the
     * sitelogin controller factory and the sitelogin route
     *
     * {@inheritDoc}
     *
     * @see \Omeka\Module\AbstractModule::getConfig()
     */
    public function getConfig ()
    {
        return include __DIR__ . '/config/module.config.php';
    }
    
    /**
     * Called on module application bootstrap, this adds the required ACL level
     * authorization for anybody to use the sitelogin controller
     *
     * {@inheritDoc}
     *
     * @see \Omeka\Module\AbstractModule::onBootstrap()
     */
    public function onBootstrap(MvcEvent $event)
    {
        parent::onBootstrap($event);
        
        /** @var Acl $acl */
        $acl = $this->getServiceLocator()->get('Omeka\Acl');
        $acl->allow(
            null,
            [
                'Sitemaps\Controller\Site\SitemapsController',
                'Sitemaps\Controller\GlobalSitemapsController',
            ],
            null
            );
    }
    
    /**
     * Attach to Laminas and Omeka specific listeners
     */
    public function attachListeners(
        SharedEventManagerInterface $sharedEventManager
        ) {
            // Attach to main settings form to add the global sitemap setting.
            $sharedEventManager->attach(
                'Omeka\Form\SettingForm',
                'form.add_elements',
                [$this, 'addSitemapsSetting']
            );

            $sharedEventManager->attach(
                'Omeka\Form\SettingForm',
                'form.add_input_filters',
                [$this, 'addSitemapsSettingFilters']
            );

            // Canonical url of the shared resources, like the global sitemap.
            $sharedEventManager->attach(
                '*',
                'view.layout',
                [$this, 'handleCanonical']
            );

            // Attach to site settings form to add the module settings
            $sharedEventManager->attach(
                'Omeka\Form\SiteSettingsForm',
                'form.add_elements',
                array(
                    $this,
                    'addSitemapsSiteSetting'
                )
                );
    }
    
    public function install(ServiceLocatorInterface $serviceLocator)
    {
        $this->setGlobalSettings($serviceLocator);
    }

    public function upgrade($oldVersion, $newVersion, ServiceLocatorInterface $serviceLocator)
    {
        if (version_compare((string) $oldVersion, '1.3', '<')) {
            $this->setGlobalSettings($serviceLocator);
        }
    }

    /**
     * Enable the sitemap of each site and the global sitemap, with the
     * preferred urls in the default site.
     */
    protected function setGlobalSettings(ServiceLocatorInterface $services): void
    {
        // The old setting was disabled by default, so a deliberate choice cannot
        // be distinguished: the sitemap is enabled on all sites.
        $siteSettings = $services->get('Omeka\Settings\Site');
        foreach ($services->get('Omeka\Connection')->executeQuery('SELECT id FROM site')->fetchFirstColumn() as $siteId) {
            $siteSettings->delete('sitemaps_enablesitemap', (int) $siteId);
            $siteSettings->delete('sitemaps_disable', (int) $siteId);
        }

        $settings = $services->get('Omeka\Settings');
        $settings->set('sitemaps_enable_global', '1');
        $settings->set('sitemaps_duplicates', 'first');
        $defaultSite = (int) $settings->get('default_site');
        $slug = $defaultSite
            ? $services->get('Omeka\Connection')->fetchOne('SELECT slug FROM site WHERE id = ?', [$defaultSite])
            : null;
        $settings->set('sitemaps_sites_order', $slug ? [$slug] : []);
    }

    public function uninstall(ServiceLocatorInterface $serviceLocator)
    {
        $settings = $serviceLocator->get('Omeka\Settings');
        $settings->delete('sitemaps_enable_global');
        $settings->delete('sitemaps_duplicates');
        $settings->delete('sitemaps_sites_order');
        $settings->delete('sitemaps_global_maxentries');

        $api = $serviceLocator->get('Omeka\ApiManager');
        $sites = $api->search('sites', [])->getContent();
        $siteSettings = $serviceLocator->get('Omeka\Settings\Site');
        
        foreach ($sites as $site) {
            $siteSettings->setTargetId($site->id());
            $siteSettings->delete('sitemaps_disable');
            $siteSettings->delete('sitemaps_enableindex');
            $siteSettings->delete('sitemaps_maxentries');
        }
    }
    
    /**
     * Add the setting of the global sitemap to the main settings form.
     */
    public function addSitemapsSetting(EventInterface $event): void
    {
        /** @var \Omeka\Form\SettingForm $form */
        $form = $event->getTarget();
        $settings = $this->getServiceLocator()->get('Omeka\Settings');
        $groups = $form->getOption('element_groups') ?: [];
        $groups['sitemaps'] = 'Sitemaps'; // @translate
        $form->setOption('element_groups', $groups);

        $form->add([
            'name' => 'sitemaps_enable_global',
            'type' => 'Radio',
            'options' => [
                'element_group' => 'sitemaps',
                'label' => 'Enable global sitemap', // @translate
                'value_options' => [
                    '1' => 'Yes', // @translate
                    '0' => 'No', // @translate
                ],
                'info' => 'Generates a sitemap index at the root of Omeka, e.g. https://myomekasite.com/sitemapindex.xml, with the urls of the public sites where the sitemap is enabled. The address https://myomekasite.com/sitemap.xml redirects to it.', // @translate
            ],
            'attributes' => [
                'id' => 'sitemaps_enable_global',
                'value' => (string) (int) $settings->get('sitemaps_enable_global', '1'),
            ],
        ]);

        $form->add([
            'name' => 'sitemaps_duplicates',
            'type' => 'Radio',
            'options' => [
                'element_group' => 'sitemaps',
                'label' => 'Resources shared by several sites', // @translate
                'info' => 'The preferred url is the one of the first site that contains the resource. It is used as canonical url too. The sites grouped as translations by the module Internationalisation are linked with hreflang in all cases.', // @translate
                'value_options' => [
                    'first' => 'Preferred url only (recommended by Google)', // @translate
                    'alias' => 'Preferred url, with the other ones as alternate links (ignored by Google)', // @translate
                    'all' => 'All urls, without canonical url', // @translate
                ],
            ],
            'attributes' => [
                'id' => 'sitemaps_duplicates',
                'value' => $settings->get('sitemaps_duplicates', 'first'),
            ],
        ]);

        $sitesOrder = $settings->get('sitemaps_sites_order', []);
        $form->add([
            'name' => 'sitemaps_sites_order',
            'type' => 'Textarea',
            'options' => [
                'element_group' => 'sitemaps',
                'label' => 'Order of the sites for the preferred url', // @translate
                'info' => 'List of site slugs, separated by a space or a new line. The sites that are not listed follow, the default site first, then by id. For example, set the sub-sites first so the resources have their preferred url in their specific site, not in the main site that groups them all.', // @translate
            ],
            'attributes' => [
                'id' => 'sitemaps_sites_order',
                'rows' => 4,
                'value' => is_array($sitesOrder) ? implode("\n", $sitesOrder) : (string) $sitesOrder,
            ],
        ]);

        $form->add([
            'name' => 'sitemaps_global_maxentries',
            'type' => 'Number',
            'options' => [
                'element_group' => 'sitemaps',
                'label' => 'Resources by file of the global sitemap', // @translate
                'info' => 'All the urls are listed, in paginated files. A resource of sites grouped as translations has one url by language.', // @translate
            ],
            'attributes' => [
                'id' => 'sitemaps_global_maxentries',
                'value' => (int) $settings->get('sitemaps_global_maxentries', 1000),
                'min' => 1,
                'max' => 50000,
            ],
        ]);
    }

    /**
     * Normalize the order of the sites as a list of slugs.
     */
    public function addSitemapsSettingFilters(EventInterface $event): void
    {
        $event->getParam('inputFilter')
            ->add([
                'name' => 'sitemaps_sites_order',
                'required' => false,
                'filters' => [
                    [
                        'name' => \Laminas\Filter\Callback::class,
                        'options' => [
                            'callback' => fn ($value) => array_values(array_unique(preg_split('~[\s,]+~', (string) $value, -1, PREG_SPLIT_NO_EMPTY))),
                        ],
                    ],
                ],
            ])
            ->add([
                'name' => 'sitemaps_global_maxentries',
                'required' => false,
            ]);
    }

    /**
     * Set the canonical url of a resource shared by several sites.
     */
    public function handleCanonical(EventInterface $event): void
    {
        $services = $this->getServiceLocator();
        $status = $services->get('Omeka\Status');
        if (!$status->getRouteParam('__SITE__')
            || !$services->get('Omeka\Settings')->get('sitemaps_enable_global', '1')
        ) {
            return;
        }

        $routeMatch = $status->getRouteMatch();
        $controller = $routeMatch->getParam('controller');
        $action = $routeMatch->getParam('action');
        if ($controller === 'Omeka\Controller\Site\Item' && $action === 'show') {
            $resourceName = 'items';
            $resourceId = (int) $routeMatch->getParam('id');
        } elseif ($routeMatch->getMatchedRouteName() === 'site/item-set') {
            $resourceName = 'item_sets';
            $resourceId = (int) $routeMatch->getParam('item-set-id');
        } else {
            return;
        }

        $slug = $services->get('Sitemaps\GlobalSitemap')
            ->canonicalSite($resourceId, $resourceName, (string) $routeMatch->getParam('site-slug'));
        if (!$slug) {
            return;
        }

        /** @var \Laminas\View\Renderer\PhpRenderer $view */
        $view = $event->getTarget();
        $headLink = $view->headLink();
        $container = $headLink->getContainer();
        foreach ($container->getArrayCopy() as $key => $item) {
            if (($item->rel ?? null) === 'canonical') {
                $container->offsetUnset($key);
            }
        }
        $headLink([
            'rel' => 'canonical',
            'href' => $view->url(null, ['site-slug' => $slug], ['force_canonical' => true], true),
        ]);
    }

    /**
     * Adds a Checkbox element to the site settings form
     * This element is automatically handled by Omeka in the site_settings table
     *
     * @param EventInterface $event
     */
    public function addSitemapsSiteSetting(EventInterface $event)
    {
        /** @var \Omeka\Form\UserForm $form */
        $form = $event->getTarget();
        
        $siteSettings = $form->getSiteSettings();
        $options = $form->getOptions();
        $options['element_groups']['sitemaps'] = 'Sitemaps';
        $form->setOption('element_groups', $options['element_groups']);
        
        $form->add([
            'name' => 'sitemaps_disable',
            'type' => 'Checkbox',
            'options' => [
                'element_group' => 'sitemaps',
                'label' => 'Disable dynamic sitemap for this site', // @translate
                'info' => 'The sitemap is generated dynamically at the root of the site, e.g.: https://myomekasite.com/s/slug/sitemap.xml, and the site is listed in the global sitemap.', // @translate
            ],
            'attributes' => [
                'id' => 'sitemaps_disable',
                'value' => (bool) $siteSettings->get('sitemaps_disable', false),
            ],
        ]);
        
        $form->add(
            array(
            'name' => 'sitemaps_enableindex',
            'type' => 'Checkbox',
            'options' => [
                'element_group' => 'sitemaps',
                'label' => 'Enable sitemap index', // @translate
                'info' => 'Use this setting if you have a large number of items and pages (i.e. more than 500). A https://myomekasite.com/s/slug/sitemapindex.xml file will be generated with a list of paginated sitemaps.', // @translate
            ],
            'attributes' => [
                'value' => (bool) $siteSettings->get(
                    'sitemaps_enableindex',
                    false
                    )
            ]
        )
        );

        $form->add([
            'type' => 'Number',
            'name' => 'sitemaps_maxentries',
            'options' => [
                'label' => 'Sitemap max entry count', // @translate
                'info' => 'Use this setting to control how many entry lines will contain a single sitemap file when using indexing', // @translate
                'element_group' => 'sitemaps'
            ],
            'attributes' => [
                'value' => $siteSettings->get('sitemaps_maxentries', 500),
                'min' => 1,
                'max' => 50000,
            ],
        ]);
        return;
    }
}