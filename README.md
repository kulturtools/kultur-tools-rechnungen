# Kultur-Tools Rechnungen

PHP validation and totals for invoice lines. [The calculation module](tax-validation.php) applies rules for tax categories, quantities and rounding. [The test matrix](tests/tax-matrix.php) covers valid totals and rejected inputs.

## Live application

Open [Kultur-Tools Rechnungen](https://kultur.tools/rechnungen) and enter the following demo entry code:

```text
s.iF+HA"khpl7>N(t\<j%2K@#8}k2;b£![,
```

The entry code opens the sign-in and registration page. To use the application, create your own account and sign in.

## Run locally

Use PHP 8.4 and run `php tests/tax-matrix.php`. WordPress is outside the test runtime.

## Source and scope

The validation module and its tests come from the Kultur-Tools Rechnungen WordPress plugin. The [invoice processing overview](ARCHITECTURE.md) also maps the original PDF and ZUGFeRD XML source files included for review. The standalone tests cover calculation behavior. Confirm the source files' distribution rights before publishing a copy.
