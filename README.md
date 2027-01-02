Netgen Tags Bundle
==================

[![Build Status](https://img.shields.io/travis/netgen/TagsBundle.svg?style=flat-square)](https://travis-ci.com/netgen/TagsBundle)
[![Code Coverage](https://img.shields.io/codecov/c/github/netgen/TagsBundle.svg?style=flat-square)](https://codecov.io/gh/netgen/TagsBundle)
[![Downloads](https://img.shields.io/packagist/dt/netgen/tagsbundle.svg?style=flat-square)](https://packagist.org/packages/netgen/tagsbundle)
[![Latest stable](https://img.shields.io/packagist/v/netgen/tagsbundle.svg?style=flat-square)](https://packagist.org/packages/netgen/tagsbundle)
[![License](https://img.shields.io/github/license/netgen/TagsBundle.svg?style=flat-square)](https://packagist.org/packages/netgen/tagsbundle)

Netgen Tags Bundle is an Ibexa DXP bundle for taxonomy management and easier classification of content, providing more functionality for tagging content than `ibexa_keyword` field type included in Ibexa core.

Implemented features
--------------------

* `eztags` field type
* Tags service and legacy SPI handler
* Event dispatching tags service
* `/tags/id/{tagId}` and `/tags/view/{tagUrl}` pages
* `TagId` and `TagKeyword` search criteria
* Solr indexing of `eztags` field type
* Tag router and path generator
* Admin interface (standalone, as well integrated into Ibexa Admin UI)
* REST interface
* HTTP cache tagging and purging

Credits
-------

Release 3.0 of this bundle was backed in [crowdfunding campaign](https://www.indiegogo.com/projects/netgen-tags-bundle-support-for-ez-platform-ui--3) by [Netmaking AS](https://netmaking.no), [Greater Stavanger](http://www.greaterstavanger.com) and others.

License and installation instructions
-------------------------------------

[License](LICENSE)

[Installation instructions](doc/INSTALL.md)

[Upgrade instructions](doc/UPGRADE.md)

[Changelogs](doc/changelogs/)

Database tables and updates
---------------------------

A new project gets the tables of the tags with `php bin/console exponential:install`. In a project that exists already,
this command creates the tables that are missing, and changes no others:

    $ php bin/console ibexa:doctrine:migrations:migrate

On MySQL and MariaDB, add `--no-all-or-nothing` if the project has `all_or_nothing` set.

Update the bundle and the core together. A core after 6.0.0.8 needs version 7.0.1 of this bundle or later:

    $ composer update se7enxweb/tagsbundle se7enxweb/exponential-platform-dxp-core --with-dependencies

One database with Exponential
-----------------------------

With `ibexa.shared_database.announce_changes` set to `true`, Exponential is also told about changes of tags: when a tag
is created, changed, moved, copied, merged, made a synonym or deleted. This needs a core after 6.0.0.8. There is no
setting of its own. The guide of the core describes what to set in Exponential:
[Changes made in the platform](https://github.com/se7enxweb/core/blob/6.x/doc/exponential-settings.md#changes-made-in-the-platform).

Unit tests
----------

There are two sets of tests available, unit tests and legacy integration tests.

### Running unit tests

    $ composer install
    $ composer test

### Running legacy integration tests

    $ composer install
    $ composer test-integration

## Copyright

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.

The copyright notices of the original authors stay valid.
