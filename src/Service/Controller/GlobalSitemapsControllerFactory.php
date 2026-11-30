<?php declare(strict_types=1);

namespace Sitemaps\Service\Controller;

use Interop\Container\ContainerInterface;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Sitemaps\Controller\GlobalSitemapsController;

class GlobalSitemapsControllerFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $services, $requestedName, array $options = null)
    {
        return new GlobalSitemapsController($services->get('Sitemaps\GlobalSitemap'));
    }
}
