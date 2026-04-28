# Related Items Carousel

Displays a "What You Might Also Like" product carousel on WooCommerce product pages. Filters results by the current user's WordPress role and CommerceBuild customer group visibility to ensure customers only see products they are permitted to view.

## Features

- **Role & Group Visibility** — Products are filtered by the logged-in user's WordPress role and CommerceBuild customer group; customers never see products outside their permitted catalogue
- **Carousel Layout** — Smooth horizontal scrolling carousel with navigation arrows and responsive breakpoints
- **Automatic Placement** — Hooks into WooCommerce product page hooks to appear below the main product section without shortcode configuration
- **Shortcode Support** — Embed with `[related_items]` on any page for a standalone related products section
- **Product Visibility Control** — Admin can manually flag products as related or excluded via post meta
- **Custom Query** — Uses WooCommerce product queries respecting all standard visibility flags (`catalog`, `hidden`, etc.)

## Requirements

- WordPress 5.8+
- PHP 7.4+
- WooCommerce 6.0+
- CommerceBuild / CFW (optional; for group-based visibility filtering)

## Installation

1. Upload the `related-items` folder to `/wp-content/plugins/`
2. Activate via **Plugins → Installed Plugins**

The carousel appears automatically on WooCommerce product pages.

## Plugin Structure

```
related-items/
├── assets/
│   ├── css/carousel.css                  — Carousel layout and animation styles
│   └── js/carousel.js                    — Scroll, arrow navigation, and resize handling
├── includes/
│   ├── class-carousel-shortcode.php      — Shortcode rendering and product query
│   └── class-product-visibility.php      — Role and group visibility filter logic
└── related-items.php                     — Plugin bootstrap and hook registration
```

## Shortcode

```
[related_items]
```

Optional attributes:

| Attribute | Default | Description |
|-----------|---------|-------------|
| `limit` | `8` | Maximum number of related products to show |
| `columns` | `4` | Cards visible at once on desktop |
| `title` | `What You Might Also Like` | Section heading |

## Author

Domonique Dantu
