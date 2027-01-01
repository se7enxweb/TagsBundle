Netgen Tags Bundle installation instructions
============================================

Requirements
------------

* Exponential Platform 6
* PHP 8.4 or later

Installation steps
------------------

### Use Composer

Run the following from your website root folder to install Netgen Tags Bundle:

```
$ composer require se7enxweb/tagsbundle
```

### Add routing configuration

Add the file `config/routes/netgen_tags.yaml` with the following content to activate Netgen Tags routes:

```yml
netgen_tags:
    resource: "@NetgenTagsBundle/Resources/config/routing.yaml"
```

### Import database tables

Netgen Tags Bundle uses custom database tables to store the tags. A new
project gets them with `php bin/console exponential:install`. In a project that exists already, use the following command.
It creates the tables that are missing, and changes no others:

```
$ php bin/console ibexa:doctrine:migrations:migrate
```

On MySQL and MariaDB, add `--no-all-or-nothing` if the project has `all_or_nothing` set.

Without that command, import the file of your database: `vendor/se7enxweb/tagsbundle/bundle/Resources/sql/mysql/schema.sql`
or `vendor/se7enxweb/tagsbundle/bundle/Resources/sql/postgresql/schema.sql`

### Update Anonymous Role permissions

Give the `Anonymous` role two permissions of the 'Tags' module:

* 'Read': without it, the field value is **empty**
* 'View': without it, the pages of the tags ask visitors to sign in

### Clear the caches

Clear the caches with the following command:

```bash
$ php bin/console cache:clear
```

### Install assets

Run the following to correctly install assets for Ibexa Admin UI:

```bash
$ php bin/console assets:install --symlink --relative
```

### Use the bundle

1) You can now load and create content with `eztags` field type

2) Use `TagsService` in your controllers to work with tags. The service is accessible through Symfony DIC, with ID `netgen_tags.api.service.tags`
