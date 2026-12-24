# Migrating from Shopify

ShopLite includes a built-in Shopify product importer, tested with stores of
around 1,000 products.

## What gets imported

- Products, variants (SKUs), prices, and inventory counts
- Product images
- Collections / categories
- Tags and product descriptions

## Steps

1. Install ShopLite and log in to the admin panel.
2. Go to the import tool in the admin panel.
3. Enter your Shopify store URL and start the import. Large catalogs are
   imported in batches, so keep the tab open until it finishes.
4. Review imported products: check variant prices, stock, and images.
5. Re-create your shipping zones, taxes, discount codes, and payment
   settings (PayPal / Stripe) — these are store configuration, not catalog
   data, and are not imported.
6. Point your domain to ShopLite when you are ready, and keep the Shopify
   store running until DNS has propagated.

## Notes

- Customer accounts and order history are not migrated; export those from
  Shopify separately if you need them for records.
- ShopLite is not affiliated with Shopify Inc. "Shopify" is a trademark of
  Shopify Inc.; it is used here only to describe migration compatibility.
