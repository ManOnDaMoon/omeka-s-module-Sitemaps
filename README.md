# omeka-s-module-Sitemaps
Module for Omeka S

This module generates dynamic individual sitemap XML files for your Omeka S sites.
Indexed URLs include items show pages, item-sets browse pages, and site pages.

The module is in early development stage and could do with more advanced usage and testing. Use at your own risk.

## Installing / Getting started

This module requires Omeka S v4

* Download and unzip in your `omeka-s/modules` directory.
* Rename the uncompressed folder to `Sitemaps`.
* Log into your Omeka-S admin backend and navigate to the `Modules` menu.
* Click `Install` next to the Sitemaps module.

## Features

This module includes the following features:

* Individual site setting to enable Sitemap generation
* Dynamically generate a sitemap.xml file for each site
* Support Sitemap indexes and paginated files, useful for large collections.
* Global setting to enable a global sitemap

### Enable Sitemap for a site

To enable the sitemap on a site of your choice:

* Navigate to your Omeka-S admin panel.
* Click on the `Sites` menu.
* Click the pencil icon next to the site you wish to configure.
* Navigate to your site `Settings` menu.
* Check the `Enable dynamic sitemap for this site` option and save.

The `sitemap.xml` file is dynamically generated: there is no file physically created on the server.
The URL for site `site-slug` is the following: `http://myomekasite.com/s/site-slug/sitemap.xml`

### Enable Sitemap indexes

* Navigate to your Omeka-S admin panel.
* Click on the `Sites` menu.
* Click the pencil icon next to the site you wish to configure.
* Navigate to your site `Settings` menu.
* Check the `Enable sitemap index` option and save.
* Select a max number of entries for each sitemap index file (default is set to 500) and save

The `sitemapindex.xml` file and the sub-indexes are dynamically generated: there is no file physically created on the server.
The main URL for site `site-slug` is the following: `http://myomekasite.com/s/site-slug/sitemap-index.xml` with separated indexes created for pages, collections and items.

### Enable the global sitemap

A global sitemap index can be generated at the root of Omeka, for example to
declare all sites at once in the robots.txt or in the search engine consoles:

* Navigate to your Omeka-S admin panel.
* Click on the `Settings` menu.
* Set the option `Enable global sitemap` in the section `Sitemaps` (enabled by
  default) and save.

The URL is `http://myomekasite.com/sitemapindex.xml`, and
`http://myomekasite.com/sitemap.xml` redirects to it. It lists the paginated
sitemaps `http://myomekasite.com/sitemap-1.xml`… with the urls of the pages,
item sets and items of the public sites where the sitemap is enabled.

### Resources shared by several sites

A resource attached to several sites has an url in each of them, so it is
duplicate content for the search engines. The option `Resources shared by
several sites` defines how they are listed:

* `Preferred url only` (default, recommended by Google): only the url in the
  first site that contains the resource is listed, and it is set as canonical
  url (`<link rel="canonical">`) of the pages of the other sites.
* `Preferred url, with the other ones as alternate links`: the other urls are
  added as `<xhtml:link rel="alternate">` without language. Google ignores
  them, but other tools may use them.
* `All urls, without canonical url`: each url is listed.

The order of the sites is defined by the option `Order of the sites for the
preferred url`, set to the default site on install and upgrade. Check it before
deploying, because the canonical urls change immediately. The sites that are not listed follow, the default site first,
then by id. When a main site groups all sub-sites, set the sub-sites first so
the resources have their preferred url in their specific site, or keep the
default order so they have it in the main site.

The sites grouped as translations by the module [Internationalisation] are a
unit: a resource is listed in each of them, with the links to the other
languages (`<xhtml:link rel="alternate" hreflang="…">`), in all modes. The
pages are linked according to the relations of pages of this module.

## Module configuration

There is no module specific configuration.

## Known issues

See the Issues page.

## Contributing

The module is in early development stage and could do with more advanced usage and testing. Contributions are welcome. Please use Issues and Pull Requests workflows to contribute.

## Links

Also check out my other Omeka S modules:

* RestrictedSites: https://github.com/ManOnDaMoon/omeka-s-module-RestrictedSites
* UserNames: https://github.com/ManOnDaMoon/omeka-s-module-UserNames
* RoleBasedNavigation: https://github.com/ManOnDaMoon/omeka-s-module-RoleBasedNavigation
* Sitemaps: https://github.com/ManOnDaMoon/omeka-s-module-Sitemaps
* Siteswitcher: https://github.com/ManOnDaMoon/omeka-s-module-SiteSwitcher

[![ko-fi](https://www.ko-fi.com/img/githubbutton_sm.svg)](https://ko-fi.com/H2H0IPOUY)

## Licensing

The code in this project is licensed under GNU GPLv3.

[Internationalisation]: https://gitlab.com/Daniel-KM/Omeka-S-module-Internationalisation
