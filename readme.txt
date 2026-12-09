=== CAD Quote Lite: 3D Printing Price Calculator and Quotes for WooCommerce ===
Contributors: bxprecision
Tags: 3d printing, 3d print quote, woocommerce, stl, price calculator
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Requires Plugins: woocommerce
Stable tag: 0.19.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Instant 3D printing quotes in WooCommerce, priced from a slice of each customer's model with your printers, materials and machine rates.

== Description ==

CAD Quote Lite adds instant quoting for 3D printed parts to a WooCommerce store, for print bureaus, print farms and manufacturers selling custom parts.

Demo: https://order.bxprecision.com.au

The customer uploads an STL, OBJ or 3MF model and chooses material, colour, quality, strength and quantity.
The model is sliced with the printer and process profiles you assign, and the price is calculated from the sliced print time and filament weight at your rates.
Walls, infill, supports and layer height are therefore reflected in the price, which a volume or weight calculator does not account for.
As with any slicer estimate, actual print time and material use can differ.
The part then goes through your normal WooCommerce cart, checkout, shipping and payment.

Slicing is done by an external service hosted by BX Precision, free for 30 slices a month per site, with paid plans beyond that.
See "Slicing service and costs" below before installing.

= Customer quoting =

* Several models in one quote, each with its own options.
* 3D preview on the build plate in the chosen colour.
* Dimensions, volume, weight and print time, showing only the figures you choose.
* An estimate straight away, replaced by the sliced price when it is ready.
* Turnaround options such as Standard, Express and Economy, each with a ready-by date and price adjustment.
* Quotes saved by email at a price held for the days you set.
* Model checks: parts outside the build volume or under your minimum part dimensions are refused, models drawn in inches can be converted, and open surfaces are flagged.

= Printers, materials and pricing =

* Any number of printers, each with its build volume, rectangular or round bed, minimum part dimensions, materials, strengths, fees and running costs.
* Printer and process profiles from the slicer's presets for Bambu Lab, Prusa, Creality, Anycubic, Elegoo, Qidi, Voron and other brands.
* Materials priced per kilogram, with any number of colours and stock status per colour.
* Quality levels with their own process profile, machine hourly rate, setup fee and minimum price.
* Strength options mapped to infill percentages.
* Quantity discounts, a startup cost per order and price rounding, shop-wide or per printer.
* Automatic orientation: parts are laid the way up that needs the least support before slicing.

= WooCommerce and workshop =

* Sell at the quoted price, by quote request only, or let the customer choose.
* Prices are calculated on your server and recalculated whenever the cart is totalled.
* Filament weight and part dimensions are passed to your shipping methods.
* Order lines carry the file, the options chosen and the slicer estimate, with a download link for the model.
* Printable job cards, one per order line.
* Quote requests and saved quotes in one list, with a payment link sent to the customer once a request is priced.
* Stats on uploads, quotes, carts and orders, with CSV export.
* The quote form is a block and a shortcode, follows your theme and has options for colours, corners, layout and wording.

= Slicing service and costs =

The plugin is free, and nothing in it is locked or time limited.
Pricing a print needs a slicing service, which the plugin connects to only when you choose to on its settings screen.

* The hosted service's free plan covers 30 slices a month for one site, on its own domain over HTTPS and reachable from the internet.
* A slice is one model sliced with one combination of quality, material and infill. Colour and quantity changes do not slice again, results are reused, and failed slices are not counted.
* When the month's slices are used, the form stops giving 3D printing prices until the next month unless you take a paid plan. Plan prices are shown in the plugin before you choose.
* The plugin can also connect to a compatible slicing service you run yourself, which has no hosted allowance. The slicing software is not included.

= Full version =

A separate paid plugin, licensed yearly, that keeps this edition's settings and orders and adds:

* Laser cutting
* Laser marking and engraving, with plate templates
* CNC cutting on plasma, waterjet, oxy-fuel and router tables
* CNC machining requests

See https://www.bxprecision.com.au/cad-quote.

== External services ==

The hosted slicing service is run by the plugin's authors, BX Precision, at https://quote-api.bxprecision.com.au.
Its terms are at https://www.bxprecision.com.au/cad-quote-terms and its privacy policy at https://www.bxprecision.com.au/cad-quote-privacy.
It slices each model with Bambu Studio and returns print time, filament weight and orientation, which the plugin prices at your rates.
The plugin contacts it only after you connect or press "Show the plans".

What is sent, and when:

* "Show the plans": a request for the list of plans.
* Opening the settings screen once connected: a request for your plan, this month's usage and the available printer and process profiles, with your site's API key and nothing about your customers.
* Connecting: your site's address and a one-off code. The service confirms the address by reading the code's hash from a public address the plugin adds (`/wp-json/tdpq/v1/hosted/proof`), which shows only that hash.
* A customer quoting: the model file, under a generic name, and the profiles, infill and orientation setting chosen. No name, email address, IP address or order detail is sent. The model is deleted from the slicing machine when its slice finishes.
* Choosing a paid plan or opening billing: you are sent to checkout and billing pages run by Stripe (https://stripe.com), which takes the payment. Stripe's terms are at https://stripe.com/legal and its privacy policy at https://stripe.com/privacy.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate CAD Quote Lite.
3. Open CAD Quote in the admin menu and follow the setup guide: connect the slicing service, choose your printer, add materials and quality levels, and create the quote page.

The form can also be added with the "CAD Quote" block or the [cad_quote] shortcode, in pages, posts, widget areas, templates and page builders.

== Frequently Asked Questions ==

= Do I have to pay for anything? =

Not for the plugin.
The hosted slicing service is free for 30 slices a month per site, and a paid plan, billed through Stripe, is needed beyond that.
The full version is a separate purchase and is not needed for 3D printing.

= Can customers change the price in their browser? =

No.
The cart keeps only the options chosen, and the price is recalculated on your server every time the cart is totalled.

= Does the stats page track my visitors? =

It records uploads, quotes and orders in your own database, sets no cookies and stores no IP addresses.
Separately, the public upload and quote endpoints are rate limited with a salted hash of the visitor's IP address, kept for a short time.

= Are uploaded models private, including on nginx? =

Models are stored under random names in their own folder, which the plugin blocks on Apache.
nginx needs one rule, and the settings screen shows it if it is missing.
Uploads that are not ordered are deleted after 30 days by default, and ordered models are kept with the order.

= What happens to my data if I delete the plugin? =

Nothing is removed unless you tick "Delete all data when the plugin is deleted" first, in which case its tables, settings and stored models are removed.

= What if I move to the full version? =

It uses the same settings, catalogue and orders.
Install and activate it, and this edition stands aside.

== Screenshots ==

1. The quote form: 3D preview, slicer figures, options, turnaround and price.
2. A printer: slicer profile, build volume, minimum part dimensions and fees.
3. Materials, priced per kilogram, with their colours.
4. Stats: uploads, conversion and quoted value.
5. A job card for the workshop.

== Source code ==

The scripts and styles in `assets/build` are minified.
Their source is in `assets/src`, and `package.json` names the build tools: run `npm install` and then `npm run build` in the plugin's folder.

3D previews use three.js, under the MIT licence, with its notice in THIRD-PARTY-NOTICES.txt.

== Changelog ==

= 0.19.5 =
* Minor updates.

= 0.19.4 =
* Minor updates.

= 0.19.3 =
* Bug fixes.

= 0.19.2 =
* Bug fixes.

= 0.19.1 =
* Bug fixes.

= 0.19.0 =
* Parts drawn standing up are now turned to lie the way they print best, with the least support, before they are priced, and the preview shows them that way. You can turn this off under 3D printing, Options. If you run your own slicing service, update it as well.

= 0.18.0 =
* Bug fixes.

= 0.17.0 =
* If you run your own slicing service, the Slicer page now shows how it is doing: jobs waiting and running, recent slice times and failures, and the processors, memory and disk it has. Update the slicing service as well to see them.

= 0.16.0 =
* Choose which figures customers see under a 3D model: size, volume, weight and print time. Ones you leave out are not sent to the customer at all.

= 0.15.0 =
* Several files in one quote: customers can drop many models or drawings at once, set each part's options, and add them all to the cart together.
* A new part starts with the choices of the one before, and one click applies the same choices to every part.
* A part that needs checking before it is ordered, such as a very small model that may be in inches, is flagged in the list.

Earlier versions are in changelog.txt.
