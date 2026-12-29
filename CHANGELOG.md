# Changelog

All notable changes to `laravel-username-generator` will be documented in this file

## 7.0.0 - 2026-12-29

- **Performance**: the lookup of duplicates uses an equality and a bounded range instead of `LIKE` and regular
  expressions. PostgreSQL and SQLite no longer read the whole table, and at most 1,000 usernames are loaded in memory.
- With 1,000 or more usernames with the same base, the next free suffix is found with a few exact lookups. It can reuse
  the suffix of a deleted record.
- **Laravel 13** and **PHP 8.5** are covered by the test suite (Testbench 11, Pest 4 and 5).
- Fixed: usernames with special characters (`.`, `_`) were treated as a pattern in the search.
- Fixed: usernames such as `larcec5abc` were counted as a duplicate of `larcec`.
- Fixed: a suffix too long for an integer generated an invalid username (`larcec9.2233720368548E+18`).
- Fixed: soft deleted records were ignored when the model inherited `SoftDeletes` from a parent class.
- **Breaking**: removed the protected method `getUsernameRegexSimilarityQuery`, which is no longer needed. To customize the search,
  override `getUsernameQuery`.

## 6.0.0 - 2026-07-12

- Support for **Laravel 10, 11, 12 and 13** (deps moved to `illuminate/database` + `illuminate/support`; dropped `spatie/laravel-package-tools`).
- **ASCII normalization** of the generated username (strips accents/diacritics and characters outside `[a-z0-9]`).
- **Multibyte-safe** first-letter extraction (`mb_substr` instead of `str_split`).
- **SQLite** support for the duplicate/suffix lookup (`GLOB`).
- Added driver tests for accents, multibyte initials and character stripping.

## 3.0.0 - 2022-04-18

- Support only for the latest version of Laravel

## 2.2.0 - 2021-07-19

- Default values were configured to the generator properties

## 2.1.2 - 2021-07-19

- String type removed from setDriver function on facade

## 2.1.1 - 2021-04-19

- Fixed bug that generated random numbers in the username

## 2.1.0 - 2021-04-18

- Add withoutTrashed method
- Remove parameter boolean in withTrashed method

## 2.0.0 - 2021-01-30

- Performance improvement
- Support for softdelete
- Support for customs drivers
- Support for multiple models
- Configuration from functions

## 1.2.0 - 2020-09-13

- Test restructuring
- Support php 8.0
- Rename config file

## 1.1.1 - 2020-09-13

- Laravel 8 compatibility

## 1.1.0 - 2020-04-15

- Code optimization

## 1.0.3 - 2020-03-04

- Refactor code quality
- Laravel 7 compatibility

## 1.0.2 - 2020-03-02

- Refactor rename facade

## 1.0.1 - 2020-01-27

- Change php version required

## 1.0.0 - 2020-01-26

- Generate user name by name
- Generate user name by email
