<?php
namespace Sitemaps\Service\Controller\Site;

use Sitemaps\Controller\Site\SitemapsController;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;

class SitemapsControllerFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $services, $requestedName, ?array $options = null)
    {
        return new SitemapsController($services->get('Sitemaps\GlobalSitemap'));
    }
}
