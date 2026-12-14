=== FurniConcierge – Room Planner for WooCommerce ===
Contributors: amineprogram
Tags: woocommerce, furniture, room planner, 2d planner, sofa
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.3.15
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let your customers place your sofas and modules in a 2D plan of their own room before they buy.

== Description ==

Fewer hesitations and returns: your customers see whether the sofa fits their living room before they buy.

FurniConcierge – Room Planner adds a 2D room planner to the product pages of a WooCommerce furniture store.

* Customers enter the size of their room, add doors, obstacles and reserved walkways, and place the pieces of the product (sofa, corner, extension, armrest, pouf…).
* Room area and free floor area (m²) shown on the plan.
* Modular products: the planner checks which pieces can be assembled and how.
* Ready-made layouts and a starting plan can be prepared by the merchant for each product.
* A library of standard pieces, CSV import / export and a visual editor help you describe your products.
* After checking the plan, customers can request a price by e-mail or WhatsApp with a summary of the plan, or open a page of your site with the summary copied, ready to paste.
* Share the plan image with the phone's share menu, or download it.
* Shortcode `[furnic_planner product="123"]` to add the planner button to a page.
* “Get started” guide: the first product ready in 3 steps.
* French, English and Arabic (right-to-left); works on mobile.

The planner does not change your prices, your cart or your orders.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin folder to `/wp-content/plugins/` or install it from the Plugins screen, then activate it.
3. Open “Room planner” in the admin menu to set the planner, then “Simulator pieces” to describe the pieces of your products.

== Quick start ==

On a new store, no product shows the planner until you tell it which products to use. Right after the first activation, the “Get started” guide (Room planner › Get started) opens and takes you through three steps, one after the other:

1. Choose which product categories use the “Classic living room” example, then “Save and continue”. Their products then show an example living room set with reference measurements.
2. Apply a piece template (optional): the guide lists up to 25 products of these categories and ticks those that have no pieces yet; choose a template, check the preview and confirm. A template gives standard measurements: adjust each product in “Simulator pieces” if needed. You can also skip this step.
3. Open one of these products in your store: the planner opens from its product page.

You can leave the guide at any time: it resumes at the step where you stopped. As long as no product shows the planner, the planner screens remind you with a “Get started” link.

== Frequently Asked Questions ==

= How do I start? =

Follow the Quick start above, or open Room planner › Get started: it asks which product categories use the example.
You can also add the pieces of a product yourself in "Simulator pieces", for example from the "Standard pieces" library or with the visual editor.

The online guide explains each step with screenshots: [Get started with Room Planner](https://docs.furniconcierge.com/en/room-planner/commencer/).

= Where is the documentation? =

At [docs.furniconcierge.com](https://docs.furniconcierge.com/en/), in English, French and Arabic. Each screen of the plugin links to its page ("Guide" link next to the title, and the Help tab at the top right of the screen). The links only open the guide in a new tab: the plugin loads nothing from this site.

= Is there a limit to the number of pieces? =

Yes: 100 pieces per product, quantities included. This is the most the planner draws and checks for one product.

= Does it work without other extensions? =

Yes. Only WooCommerce is required.

= Where is the planner shown? =

On the product pages of products that have pieces, with its own button. You can also place it in a page with the shortcode `[furnic_planner product="123"]`.

= What happens to my data when I delete the plugin? =

Nothing is deleted unless you check “Delete the 2D simulator data when the plugin is deleted” in the planner settings.

= How is the planner translated? =

The administration uses the standard WordPress translations (text domain `furniconcierge-room-planner`); French and Arabic are included. The planner shown to your customers uses its own catalogs in `languages/planner/` (French, English and Arabic). Each text can be customized in the planner settings; these customizations are kept when the plugin is updated. A catalog added to `languages/planner/` offers another language, but plugin updates replace that folder: keep a copy and add it again after each update.

= Can an add-on extend the planner? =

Yes, through extension points that only add data and never change the planner's own answers: the filters `furnic_planner_product_data` (data added to a product) and `furnic_planner_validated_response` (keys added to the answer of a checked plan, with the add-on choices sent in the optional `extensions` parameter), and the browser events `furnic:planner-extension-slot` (a box created in the planner panel on request), `furnic:planner-validate-request` and `furnic:planner-validated-response`. An error in an add-on filter is ignored and the planner keeps its own answer.

== Privacy ==

The plugin makes no automatic call to an outside service, loads no external code and collects no statistics. Data leaves the visitor's browser only in the cases below, each started by the visitor.

* When the planner opens, it asks your own site for the product's pieces (the request carries only the product ID).
* The visitor's plan and chosen language are kept in the visitor's own browser (local storage), to resume the plan later; they stay there until the browser clears them.
* When the visitor checks, downloads or shares a plan, the plan, the product and the language are sent to your own site to be checked.
* "Share" may open the device's share menu; the plan image then goes to the app the visitor picks.
* "Request a price" uses the address you set in the planner settings. E-mail: the visitor's mail app opens with a summary of the plan. WhatsApp: the WhatsApp link opens with the summary in it, so WhatsApp receives the summary when the link opens. Web page: the page opens and the summary is copied to the visitor's clipboard, to paste if they wish (if the browser refuses the copy, the summary is shown instead).
* To limit abuse, the plugin keeps a request counter per visitor address for 24 hours; the counter is stored under a hash of the address, not the address itself.
* When the plugin is deleted, its data is removed from each site that checked "Delete the 2D simulator data when the plugin is deleted" in the planner settings (counters kept in an external object cache simply expire within 24 hours).

== Screenshots ==

1. The 2D planner on a product page: room size, ready-made layouts and the selected piece.
2. The plan with its measurements, room area and free floor area.
3. Simulator pieces of a product, with their measurements and quantities.
4. The visual piece editor.
5. The library of standard pieces shared by all products.
6. Planner settings: simulator on or off, store name and logo, price request.

== FurniConcierge Pro ==

Room Planner is complete and free, with no time limit and no locked feature. FurniConcierge Pro is a separate, paid extension built on it: a sales chat for your store, the price calculated from the measurements and options, quote requests with the plan attached and quick orders. Learn more at https://www.furniconcierge.com/.

In the administration, Room Planner shows a "FurniConcierge Pro" page in its own menu, two links on the Plugins screen ("Upgrade to Pro" and "Pro") and two short tips in its own screens; each tip can be dismissed for good. This presentation makes no network request, and it disappears when FurniConcierge Pro is active. Nothing about it is shown to your customers.

== Source code ==
All JavaScript and CSS files are included unminified in this plugin.

== Changelog ==

= 2.3.15 =
* Security hardening: stricter input sanitization and validation.
* The "Get started" reminder can be dismissed for good.

= 2.3.14 =
* Plugin header: the plugin URI is removed, as it repeated the author URI.

= 2.3.13 =
* Links to the online guide from each screen, help tabs and contextual help.

= 2.3.12 =
* Admin: the help text of "Products of the same model" uses a neutral example ("Sofa A" / "Living room A") instead of store product names.

= 2.3.11 =
* Admin: an empty "Reference product ID" (fallback compositions) is shown empty instead of 0, and an initial quantity is never shown above the piece maximum, so the settings can be saved again.
* Admin (layouts): a saved quantity above a lowered piece maximum is kept, flagged with "quantity above the maximum" and no longer blocks the form; "Remove this layout" always lets the form be sent.

= 2.3.10 =
* Admin: neutral wording for the notice shown after the pieces provided by a product sheet extension are copied into the planner.

= 2.3.9 =
* Readme: clearer description, Quick start and FAQ (including the limit of 100 pieces per product); the description now lists doors, obstacles and reserved walkways, as in the planner.
* Plugin header: link to the author's website. No change in the planner.

= 2.3.8 =
* Get started: the guide now takes you through its three steps one after the other (categories, optional piece template, see the planner) and resumes where you stopped.
* New FurniConcierge logo: admin menu icon and the “Get started” guide.

= 2.3.7 =
* Getting started: a new screen guides you in three steps until a first product shows the planner; it opens once after the first activation.
* Until a product shows the planner, the planner screens show a reminder and the Plugins screen a “Get started” link.
* Readme: Quick start section.

= 2.3.6 =
* "FurniConcierge Pro" page: new, sharper screenshots (high-density images shown at the same width as before).

= 2.3.5 =
* "FurniConcierge Pro" page: screenshots are shown at their own size, so the price screenshot is readable.

= 2.3.4 =
* Getting started: a FAQ entry explains how to show the planner on your first products.
* The example living room set is named in the language of the site.
* A "FurniConcierge Pro" page in the planner menu presents the separate paid extension; tips in two planner screens can be dismissed.

= 2.3.3 =
* Texts: the planner now speaks of the "product sheet" where it used another extension's name.
* Readme: privacy section; tested with WooCommerce 11.3.

= 2.3.2 =
* Pieces screen: a product with more than 100 pieces in total is refused with a clear message (the simulator shows 100 pieces at most); the planner warns the visitor for older data instead of silently leaving pieces out.
* Pieces screen: a product is "Ready" only if its starting plan also passes the use rules the customer will see (passages between facing parts).
* The planner button and shortcode are shown when the fallback library offers an example for the product.
* Free area: exact area when several furniture pieces or obstacles overlap, limited to the room.
* Adding or duplicating an element is much faster on a crowded plan and no longer freezes the page; if the search for a free place takes too long, it stops with its own message.
* Requests per day: counted over a fixed 24-hour period.
* Multisite: deleting the plugin removes the data of each site that asked for it.
* Visual editor: pieces can be selected with Enter or Space and moved with the arrow keys (Shift: 10 cm).
* Better contrast of the main button; cut corners and free walls listed with their own measures; loading message, rotation and removed modules translated.

= 2.3.1 =
* Pieces screen: when a corner does not match the join depth, the message gives the join sides of the corner, the join depth of the pieces and, for a bevelled corner, the bevel that would match.
* Pieces screen: when the order of the list keeps the simulator from connecting the pieces, the product sheet proposes the piece to move.
* Pieces screen: notice on an incomplete product whose pieces the simulator shows without connecting them.

= 2.3.0 =
* Settings show the store name and the button texts in the language of the administration screen only; other languages are set in the translation customization (keys "store_name", "check_plan", "request_price"). Values saved in the former Arabic fields are kept and moved there.
* A custom button text is shown only in its own language; other languages show the standard translated text.
* Several product categories per example family (fallback 2D compositions).
* The product list of the pieces screen shows the products of the planner categories and the products that already have pieces, with a link to the whole catalog.
* Visual editor: pieces listed in plan order, a piece added without selection stays at the end of the composition, clearer help and confirmation texts.
* Link to the CSV import next to the export of a product.
* Code comments rewritten to explain the code only; the larger functions are documented.

= 2.2.0 =
* Extension points for add-ons: data added to a product (filter `furnic_planner_product_data`), choices sent with the plan check (`extensions`), keys added to the answer of a checked plan (filter `furnic_planner_validated_response`), and three browser events (`furnic:planner-extension-slot`, `furnic:planner-validate-request`, `furnic:planner-validated-response`). An add-on can only add keys, never remove or replace the planner's own. Without an add-on, nothing changes.

= 2.1.4 =
* The planner reads its interface texts from its language catalogs by key, instead of recognising French sentences; the displayed texts are unchanged in French, English and Arabic. A planner text changed by an extension (filter `furnic_planner_messages`) is now shown in the planner interface too.
* Server-side plan check split into smaller checks, with the same answers and error messages.

= 2.1.3 =
* Code formatted to the WordPress coding standards (readable lines, one statement per line), with no change in behaviour.
* Long administration and image functions split into smaller ones.
* Translator comments placed next to every text with placeholders.
* The loading message of the planner is no longer rewritten after a very fast opening.

= 2.1.2 =
* The planner opens faster: its files are requested together instead of one after the other.
* While the planner loads, or if loading fails, a message is shown at the top of the screen when the planner button itself is hidden (click to close it).
* Public REST parameters are declared in the API schema (same responses as before).

= 2.1.1 =
* WordPress coding standards (Plugin Check): administration output escaped with wp_kses, explicit nonce checks, translator comments. No visible change.

= 2.1.0 =
* Free area (m²) shown next to the room area.
* Administration fully translated into Arabic.

= 2.0.0 =
* First stable version.
