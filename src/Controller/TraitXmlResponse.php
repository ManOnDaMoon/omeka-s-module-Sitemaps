<?php declare(strict_types=1);

namespace Sitemaps\Controller;

use Laminas\View\Model\ViewModel;

/**
 * Output a sitemap with the headers of the http cache.
 *
 * The search engines that revisit the sitemaps get a "304 Not Modified" when
 * nothing changed, so the repeated requests are cheap.
 */
trait TraitXmlResponse
{
    /**
     * @return \Laminas\View\Model\ViewModel|\Laminas\Http\Response
     */
    protected function xml(callable $view, string $template, int $lastChange)
    {
        /** @var \Laminas\Http\Response $response */
        $response = $this->getResponse();
        $headers = $response->getHeaders();
        $headers->addHeaderLine('Cache-Control', 'public, max-age=' . \Sitemaps\Stdlib\GlobalSitemap::CACHE_LIFETIME);
        if ($lastChange) {
            $headers->addHeaderLine('Last-Modified', gmdate('D, d M Y H:i:s', $lastChange) . ' GMT');
            $since = $this->getRequest()->getHeaders()->get('If-Modified-Since');
            $sinceTime = $since ? strtotime($since->getFieldValue()) : false;
            if ($sinceTime && $sinceTime >= $lastChange) {
                return $response->setStatusCode(304);
            }
        }
        $headers->addHeaderLine('Content-Type', 'application/xml');
        /** @var \Laminas\View\Model\ViewModel $viewModel */
        $viewModel = $view();
        return $viewModel
            ->setTemplate($template)
            ->setTerminal(true);
    }
}
