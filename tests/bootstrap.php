<?php declare(strict_types=1);

require dirname(__DIR__, 3) . '/modules/Common/tests/Bootstrap.php';

\CommonTest\Bootstrap::bootstrap(
    [
        'Common',
        'Sitemaps',
        // Optional: groups of sites as translations.
        '?Internationalisation',
    ],
    'SitemapsTest',
    __DIR__ . '/SitemapsTest'
);
