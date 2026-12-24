# Theme development

ShopLite themes are plain PHP templates — no build step, no template engine.

## Structure

```
themes/
  your-theme/
    theme.json          # name, description, version, editable settings
    assets/
      style.css
      app.js
    templates/
      header.php        # site header / navigation
      footer.php
      home.php          # homepage
      list.php          # product listing
      collection.php    # collection page
      product.php       # product detail
      card.php          # product card used in grids
      cart.php
      checkout.php
      account.php       # customer account
      page.php          # static page
      blog.php / blog_post.php
      landing.php / topic.php / success.php
```

## Creating a theme

1. Copy `themes/default/` to `themes/your-theme/`.
2. Edit `theme.json`: set `name`, `description`, `version`, and the
   `settings` store owners can edit in the admin panel (each setting has a
   `label` and a `default` value).
3. Restyle `assets/style.css` and adjust templates as needed.
4. Switch to your theme in the admin panel (store decoration → themes).

Templates receive the same data as the built-in themes; the fastest way to
learn the variables is to read the `default` templates, which are commented
in the code. Keep templates framework-free so stores stay fast on cheap hosting.

If you build a theme others could use, open a pull request or an issue —
community themes are very welcome.
