# prestashop-them

A Persian (right-to-left) flower shop theme for PrestaShop 9.2.

## The theme

`golbarg/` is a child theme of PrestaShop's Hummingbird: it holds only what differs.

- Colours, fonts and corner shapes: first block of `golbarg/assets/css/custom.css`.
- Changed templates: `golbarg/modules/` (same paths as in Hummingbird).
- Fonts (SIL Open Font License): Markazi Text for headings, Vazirmatn with Persian digits for text.

`./dev/use-theme.sh` links it into the local shop, activates it and loads made-up sample products.
**It deletes PrestaShop's demo products and changes the shop name and logo**; `--no-demo` skips that.

## Local PrestaShop

```bash
./dev/setup.sh   # once: PrestaShop 9.2.2 + PHP 8.5 + MySQL 5.7 in ~/ps-env (demo data)
./dev/start.sh   # http://localhost:8080/ and /admin-dev/
```

The shop is installed in Persian (right-to-left, Rial). To wipe it and start again, with
`start.sh` running: `./dev/install-shop.sh`, or in English:
`SHOP_LANG=en SHOP_COUNTRY=ie SHOP_NAME=Shop ./dev/install-shop.sh`.

Linux x86_64 with Node 20+, gcc and zip. Nothing is installed system-wide.
The admin user is `admin@example.com`; its generated password is in `~/ps-env/admin-password.txt`.
For local development only.
