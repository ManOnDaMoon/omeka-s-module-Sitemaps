# omeka-s-module-Sitemaps

Module for Omeka S

This module generates dynamic sitemap XML files for each site of Omeka S and a
global sitemap at the root of Omeka for all sites. Indexed URLs include items
show pages, item-sets browse pages, and site pages.

The module is in early development stage and could do with more advanced usage
and testing. Use at your own risk.

## Installing / Getting started

This module requires Omeka S v4

* Download and unzip in your `omeka-s/modules` directory.
* Rename the uncompressed folder to `Sitemaps`.
* Log into your Omeka-S admin backend and navigate to the `Modules` menu.
* Click `Install` next to the Sitemaps module.

## Features

This module includes the following features:

* Dynamically generate a sitemap.xml file for each site, enabled by default
* Automatic sitemap indexes and paginated files for large collections
* Global sitemap at the root of Omeka, enabled by default

### Enable Sitemap for a site

The sitemap is enabled by default for each site, on install and upgrade too. To
disable it on a site:

* Navigate to your Omeka-S admin panel.
* Click on the `Sites` menu.
* Click the pencil icon next to the site you wish to configure.
* Navigate to your site `Settings` menu.
* Check the option `Exclude this site from the sitemaps` and save.

The site is then removed from the global sitemap too, and the resources shared
with other sites get their preferred url in the next site. Private sites are
always excluded.

The `sitemap.xml` file is dynamically generated: there is no file physically created on the server.
The URL for site `site-slug` is the following: `http://myomekasite.com/s/site-slug/sitemap.xml`.

### Sitemap indexes

When a site has more pages, item sets and items than the option `Sitemap max entry count`
of the site settings (500 by default), its sitemap is automatically an index of
paginated sitemaps: `http://myomekasite.com/s/site-slug/sitemap.xml` redirects
to `http://myomekasite.com/s/site-slug/sitemapindex.xml`, that lists `sitemap-1.xml`,
`sitemap-2.xml`, etc. for the pages, the item sets and the items. The files are
dynamically generated: there is no file physically created on the server.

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
item sets and items of the public sites where the sitemap is enabled. The
option `Resources by file of the global sitemap` (1000 by default) sets the
number of resources of each file; a resource of sites grouped as translations
has one url by language.

To declare it to the search engines, add it in the file `robots.txt` at the root
of the domain, and declare only this one in the search engine consoles:

```
Sitemap: https://myomekasite.com/sitemapindex.xml
```

The counts of the resources are cached for one hour, or until a resource or a
page is saved, and the sitemaps are sent with the headers of the http cache
(`Last-Modified`, `Cache-Control`), so the search engines that revisit them get
a short answer "304 Not Modified" when nothing changed.

The sitemap of each site lists the same urls than the global sitemap for this
site, so the resources shared by several sites are listed once in all cases. A
sitemap can list only the urls of its own domain, so when each site has its own
domain, disable the global sitemap and declare the sitemap of each site in the
`robots.txt` of its domain: each site lists then all its resources and keeps
its canonical urls.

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

The order of the sites is defined by the option `Order of the sites for the preferred url`,
set to the default site on install and upgrade. Check it before deploying,
because the canonical urls change immediately. The sites that are not listed
follow, the default site first, then by id. When a main site groups all sub-sites,
set the sub-sites first so the resources have their preferred url in their
specific site, or keep the default order so they have it in the main site.

The sites grouped as translations by the module [Internationalisation] are a
unit: a resource is listed in each of them, with the links to the other
languages (`<xhtml:link rel="alternate" hreflang="…">`), in all modes. The
pages are linked according to the relations of pages of this module.

## Module configuration

There is no module specific configuration. The options are set in the main
settings (section `Sitemaps`) and in the settings of each site:

| Settings      | Option                                     | Default            |
|---------------|--------------------------------------------|--------------------|
| Main settings | `Enable global sitemap`                    | Yes                |
| Main settings | `Resources shared by several sites`        | Preferred url only |
| Main settings | `Order of the sites for the preferred url` | The default site   |
| Main settings | `Resources by file of the global sitemap`  | 1000               |
| Site settings | `Exclude this site from the sitemaps`      | No                 |
| Site settings | `Sitemap max entry count`                  | 500                |

The module [Internationalisation] adds the same links to the translations in the
header of the pages (`<link rel="alternate" hreflang="…">`).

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
