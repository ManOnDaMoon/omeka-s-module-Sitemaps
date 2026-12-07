<?php declare(strict_types=1);

namespace Sitemaps\Service\Controller\Site;

use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;
use Sitemaps\Controller\Site\SitemapsController;

class SitemapsControllerFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $services, $requestedName, ?array $options = null)
    {
        return new SitemapsController($services->get('Sitemaps\GlobalSitemap'));
    }
}
