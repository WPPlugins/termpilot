=== TermPilot ===
Contributors: alexandrpolyakov
Tags: category order, taxonomy order, term order, sort categories, drag and drop
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Drag-and-drop order for categories, tags and custom taxonomies, applied in the SQL query so it survives caching. Imports your existing order.

== Description ==

TermPilot lets you put categories, tags and custom taxonomy terms in any order you like. Choose which taxonomies get manual order in the settings; categories are enabled by default.

**Where the order applies**

For an enabled taxonomy, the manual order replaces the default sorting by name. That covers the usual places where WordPress lists terms: category widgets, `wp_list_categories()`, `get_terms()` and `get_categories()` without an explicit `orderby`, the categories and tags of a post, the category checklist in the editor and the term lists in the admin.

The order is not applied when the code asks for a different sorting on purpose: by count, slug, ID, a meta value or an include list. A term list in the admin that you sort by clicking a column header also keeps that sorting. `wp_dropdown_categories()` sorts by ID by default; pass `'orderby' => 'name'` to it to use the manual order. WooCommerce product categories are not offered because WooCommerce has its own ordering for them.

**Why the order survives caching**

Some ordering plugins fetch the terms first and re-sort them in PHP, so a call that bypasses their filters, or a result served from a cache, can come back in a different order. TermPilot sets the order in the SQL query itself, so WordPress caches an already ordered result. Persistent object caches are supported.

**Easy to use**

* Posts → Term Order: drag a row by its handle, move it with ↑ ↓, or type its position.
* Hierarchical taxonomies are ordered level by level; child terms move together with their parent.
* "Sort A–Z" and "Undo changes" buttons, a warning before leaving with unsaved changes.
* An "Order" link next to every term in the term list opens its level with the term highlighted.
* A new term is added last among its siblings.
* Works without JavaScript too.

**Switching from another plugin**

On activation TermPilot imports the order from Custom Taxonomy Order and Category Order and Taxonomy Terms Order (both keep it in a `term_order` column) and enables the same taxonomies. Their data is never changed or deleted. While one of them is still active, TermPilot reminds you to deactivate it.

**Fast on large sites**

Positions are written in bulk: saving a level or adding a term costs a handful of queries even with thousands of terms. Nothing is loaded on the front end besides one small option.

**For developers**

* `'termpilot' => false` in `get_terms()` arguments skips the manual order for that query.
* `'orderby' => 'termpilot'` (or `name`, the default) uses it.
* Filters: `termpilot_apply`, `termpilot_exclude_taxonomies`. Action: `termpilot_order_updated`.

**Translations**

TermPilot is translation-ready. Translations are provided through translate.wordpress.org.

== Installation ==

1. Install the plugin from Plugins → Add New, or upload the zip and activate it.
2. If you used Custom Taxonomy Order or Category Order and Taxonomy Terms Order, deactivate it. Its order has already been imported.
3. Go to Posts → Term Order. Categories are enabled by default; enable tags or custom taxonomies in the settings at the bottom of the screen.

== Frequently Asked Questions ==

= Which queries are reordered? =

Every term query that includes an enabled taxonomy and is sorted by name (the WordPress default), `term_order` or `termpilot`. Queries that explicitly sort by something else (count, slug, ID, a meta value, an include list) are left as they are, and so is a term list in the admin after you click a column header.

= Why is a dropdown of categories still sorted by ID? =

`wp_dropdown_categories()` sorts by ID unless told otherwise. Pass `'orderby' => 'name'` to it and the manual order applies.

= Does it work with WooCommerce product categories? =

WooCommerce has its own drag-and-drop ordering for product categories, so TermPilot does not offer them. Product tags and attributes can be enabled.

= What happens when I deactivate or delete the plugin? =

Deactivating keeps the order, so it is back when you activate again; meanwhile terms are sorted by name. Deleting the plugin removes the stored order and settings.

= Does it support multisite? =

Yes. Each site has its own order and settings.

== Screenshots ==

1. Ordering the top level of categories.
2. Ordering the children of a category.
3. Settings and import from another plugin.
4. The category list follows the manual order.

== Changelog ==

= 1.0.0 =
* First public release.

== Upgrade Notice ==

= 1.0.0 =
First public release.
