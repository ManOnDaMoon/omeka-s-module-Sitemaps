<?php declare(strict_types=1);

namespace Sitemaps\Service\ControllerPlugin;

use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;
use Sitemaps\Mvc\Controller\Plugin\SitemapsList;

class SitemapsListFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $services, $requestedName, ?array $options = null)
    {
        return new SitemapsList($services->get('Omeka\ApiManager'));
    }
}
