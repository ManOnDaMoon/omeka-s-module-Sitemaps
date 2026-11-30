<?php declare(strict_types=1);

namespace Sitemaps\Service\Stdlib;

use Interop\Container\ContainerInterface;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Sitemaps\Stdlib\GlobalSitemap;

class GlobalSitemapFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $services, $requestedName, array $options = null)
    {
        return new GlobalSitemap(
            $services->get('Omeka\Connection'),
            $services->get('Omeka\ModuleManager'),
            $services->get('Omeka\Settings'),
            $services->get('Omeka\Settings\Site')
        );
    }
}
