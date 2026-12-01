# GePG Tanzania integration guide

<img src="docs/assets/gepg-tanzania-app-icon.png" alt="GePG Tanzania emblem" width="72">

[![Laravel](docs/assets/laravel-sticker.svg)](docs/examples/laravel)
[![PHP](docs/assets/php-sticker.svg)](docs/examples/php)
[![Python](docs/assets/python-sticker.svg)](docs/examples/python)
[![Django](docs/assets/django-sticker.svg)](docs/examples/django)

An independent developer guide for institutions connecting a billing system to
Tanzania’s Government Electronic Payment Gateway (GePG). It covers onboarding,
bill submission, control numbers, payment notifications, signed XML, cancellation,
and reconciliation.

**[Open the live GePG integration guide](https://heed725.github.io/Gepg-Repo/docs/)**

## Disclaimer

This independent, community-maintained guide is provided for education and
integration testing. The GePG name and emblem are used for identification only.

The examples refer to the public GePG API v3.0 and use synthetic data.
For production, follow the current specification, endpoints, certificates, and
test cases issued to your institution by the GePG onboarding team. If any
guidance here is unclear or differs from your integration pack, consult the
original documents and ask GePG support to confirm before proceeding. Keep live
credentials, private keys, and payment data out of public repositories.

[Official GePG documents](https://www.gepg.go.tz/documents/) · [GePG support](mailto:gepg.support@hazina.go.tz)

- [Integration guide source](docs/index.html)
- [Local setup and framework instructions](docs/examples/README.md)
- [Download all sample code and XML](docs/gepg-code-examples.zip)
- [Official GePG documents and registration forms](https://www.gepg.go.tz/documents/)
- [Public Bill and Payment Posting API v3.0](https://www.gepg.go.tz/wp-content/uploads/2019/02/API-BillAndPaymentInformationPostingAPIv3.0.pdf)

## Local preview

Run from the repository root and open <http://localhost:8000>.

```sh
python -m http.server 8000 --directory docs
```

To publish the guide with GitHub Pages, choose **Settings → Pages → Deploy from a branch**
and select **main → /docs**.

## Credits

The Tanzania Ministry of Finance publishes the GePG app emblem. See the [artwork
credits](docs/assets/credits.txt). The [GePG Java project](https://github.com/zechtz/gepg-java)
is a separate community Java reference.
