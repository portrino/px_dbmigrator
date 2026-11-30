# TYPO3 extension `px_dbmigrator`

[![Latest Stable Version](https://poser.pugx.org/portrino/px_dbmigrator/v/stable)](https://packagist.org/packages/portrino/px_dbmigrator)
[![TYPO3 13](https://img.shields.io/badge/TYPO3-13-orange.svg?logo=typo3)](https://get.typo3.org/version/13)
[![TYPO3 14](https://img.shields.io/badge/TYPO3-14-orange.svg?logo=typo3)](https://get.typo3.org/version/14)
[![Total Downloads](https://poser.pugx.org/portrino/px_dbmigrator/downloads)](https://packagist.org/packages/portrino/px_dbmigrator)
[![Monthly Downloads](https://poser.pugx.org/portrino/px_dbmigrator/d/monthly)](https://packagist.org/packages/portrino/px_dbmigrator)
[![CI](https://github.com/portrino/px_dbmigrator/actions/workflows/ci.yml/badge.svg)](https://github.com/portrino/px_dbmigrator/actions/workflows/ci.yml)

> Database Migrator for TYPO3

## 1 Features

Today TYPO3 projects are mostly developed and deployed using git. The **PxDbmigrator** extension can help you to work 
with SQL changes in this environment. Apply SQL changes on all developer instances or even deploy changes to your 
Production or Staging systems.

### 1.1 What it does

The **PxDbmigrator** extension provides a command that executes migration files (e.g. `*.sql` files or `*.sh` or 
`*.typo3` files) that you place in a configurable directory. 
Once the command is called it checks for new migration files and "executes" them in the given order.

* `*.sql`: executed with the `mysql` client against the default database connection
* `*.sh`: executed with `sh` in the web root
* `*.typo3`: every line (except empty ones and comments starting with `#` or `//`) is passed to the TYPO3 CLI, e.g.
  `cache:flush`. `*.typo3cms` is the former name of this file type and still works. Don't rename existing
  `*.typo3cms` files: the migrator remembers executed files by their file name, so a renamed file is executed again.

So if you want to distribute a SQL Command (e.g. an INSERT/ REPLACE statement for a new record) across your 
installations, just create a file with a unique name and push it into your repository. Once others pull it and execute 
the **PxDbmigrator** command, they will have your changes applied!

It's recommended to automate the execution of the command using composer pre- or post- scripts.

## 2 Usage

### 2.1 Installation

#### Installation using Composer

The **recommended** way to install the extension is using [composer](https://getcomposer.org/).

Run the following command within your Composer based TYPO3 project:

```
composer require portrino/px_dbmigrator
```

#### Installation as extension from TYPO3 Extension Repository (TER)

Download and install the [extension](https://extensions.typo3.org/extension/px_dbmigrator) with the extension manager
module.

### 2.2 Setup

After finishing the installation, head over to the extension settings and adjust the given settings to your needs.

So, a possible configuration in the `LocalConfiguration.php` of a composer managed TYPO3 installation could look like:

```
return [

    ...
    
    'EXTENSIONS' => [
    
        ...
        
        'px_dbmigrator' => [
            'migrationFolderPath' => '',
            'mysqlBinaryPath' => '/usr/bin/mysql',
            'typo3BinaryPath' => '',
        ],
        
        ...
        
    ],
    
    ...
    
];
```

Relative paths are resolved from the web root. If `migrationFolderPath` is empty, the folder `migrations` in the
project root is used (and created if missing), so migrations stay outside a separate web root like `public/`. In
installations whose web root is the project root (classic mode or Composer `web-dir: .`), block web access to that
folder in your web server configuration. Installations that kept the former default `migrations` still use the folder
in the web root; to move it, move the files and empty the setting. Executed migrations are tracked by file name, so
moved files are not executed again.

If `typo3BinaryPath` is empty, `*.typo3` files are run with
`vendor/bin/typo3` in the project root (Composer mode) or `typo3/sysext/core/bin/typo3` (classic mode). Set it if your
Composer `bin-dir` differs.

`typo3BinaryPath` replaces the former setting `typo3cmsBinaryPath` (named after the `typo3cms` binary of older
`helhum/typo3-console` versions). An existing `typo3cmsBinaryPath` keeps working as long as `typo3BinaryPath` is empty.
Its former default `./vendor/bin/typo3` is ignored in favour of the default above.

### 2.3 Invoke

Use the TYPO3 CLI to invoke the command to execute the migrations:

```
./vendor/bin/typo3 migration:migrateall
```


## 3 Troubleshooting

If the execution of a migration file fails, the associated registry entry of the last executed file won't be stored in 
the database and the file will be executed again on the next run. Notice that it already might have done changes to your
database before it crashed!

If you want to see which migration was executed last, you can check the database table `sys_registry` with the namespace
`PxDbmigrator`.

## 4 FAQ

#### Can I use timestamps as migration numbers/ filename prefix?

Sure. This is indeed the recommended way to do it, as the filename already contains the date of creation and the files 
are sorted correctly by name.

#### Do I need the leading zeros?

No, you can also use `1.sql` and so on. But as already mentioned above, the recommended way is to use timestamps.
Example: `1696560849-adds-some-required-pages.sql`

#### Can I undo a migration?

No, the migrator only knows one direction. You’ll need to do it manually.

## 5 Compatibility

| PxDbmigrator | TYPO3       | PHP       | Support / Development                |
|--------------|-------------|-----------|--------------------------------------|
| 3.x          | 13.4 - 14.x | 8.2 - 8.5 | features, bugfixes, security updates | 
| 2.x          | 12.4        | 8.1 - 8.2 | bugfixes, security updates           | 
| 2.x          | 11.5        | 7.4 - 8.1 | bugfixes, security updates           |
| 2.x          | 10.4        | 7.2 - 7.4 | bugfixes, security updates           |

## 6 Authors

* See the list of [contributors](https://github.com/portrino/px_dbmigrator/graphs/contributors) who participated in this project.

#### Based on other great extensions:

* [etobi/typo3-migrator](https://github.com/etobi/typo3-migrator) by Tobias Liebig
* [smichaelsen/typo3-migrator](https://github.com/smichaelsen/typo3-migrator) by Sebastian Michaelsen
