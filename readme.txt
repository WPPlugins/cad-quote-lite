=== CAD Quote Lite: 3D Printing Quotes for WooCommerce ===
Contributors: bxprecision
Tags: 3d printing, instant quote, woocommerce, stl, quote calculator
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Requires Plugins: woocommerce
Stable tag: 0.19.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Instant 3D printing quotes for WooCommerce. Customers upload a model, see a price worked out from a real slice, and buy it.

== Description ==

Customers upload a 3D model, see it in a 3D preview, choose a material, colour, quality and strength, and get a price straight away.
The price is worked out from a real slice of their model, so print time and material use match what you will actually print.
They add it to the normal WooCommerce cart and pay through your existing checkout.

* Upload STL, OBJ and 3MF files.
* Live 3D preview on the printer bed, in the chosen colour.
* Size, volume, weight and print time shown to the customer.
* Materials set up once, with any number of colours underneath, and an in stock switch per colour.
* Quality levels with their own machine rate, minimum price and optional setup fee.
* Any number of printers, each with its own size, round or rectangular bed, smallest part, strengths, materials, setup fee, minimum price and extra costs, sorted into groups if you have many.
* Quantity discounts and a startup cost per order, set shop-wide or per printer.
* Sell at the price shown, by quote request, or let the customer choose.
* Prices are always calculated on your server and re-checked in the cart.
* Orders show the file, the choices made and the estimate, with a download button for the model.
* Real weight and dimensions are passed to your shipping methods.
* A stats page showing how many uploads become quotes, carts and orders.
* Printable job cards for the workshop, one per part ordered.
* The quote page follows your theme, with options for colours, corners, layout and wording.

Everything listed here is in this plugin and is free to use.

A hosted slicing service works out the print time and material for each model.
It has a free plan, and you connect to it from the plugin's settings screen: see External services below.

= Full version =

There is also a full version of CAD Quote, a separate download sold by BX Precision as a paid yearly licence.
It adds quoting for laser cutting, laser marking and engraving with plates from your own templates, CNC cutting, and CNC machining requests.
See https://www.bxprecision.com.au/cad-quote.

== External services ==

This plugin needs a slicing service to price a 3D print, and connects to one only after you choose it on the plugin's settings screen.
Until then it contacts no outside server.

The hosted service is run by the plugin's authors, BX Precision, at https://quote-api.bxprecision.com.au.
Its terms are at https://www.bxprecision.com.au/cad-quote-terms and its privacy policy at https://www.bxprecision.com.au/cad-quote-privacy.
It slices each uploaded model with Bambu Studio and returns the print time and material use, which the plugin turns into a price with your rates.

What is sent, and when:

* When you press "Show the plans": a request for the list of plans.
* When you open the plugin's settings screen once connected: a request for your plan, your usage this month and the list of printers and print settings. These carry your site's API key and nothing about your customers.
* When you connect: your site's address, and a one-off code. To give each site one free allowance, the service confirms the address by reading the hash of that code back from your site, at a public address the plugin adds for this purpose (`/wp-json/tdpq/v1/hosted/proof`). That address shows the hash and nothing else.
* When a customer asks for a price: the model file they uploaded and the print settings chosen (printer, material preset, quality preset, infill). No name, email address, IP address or order detail is sent.
* When you choose a paid plan or open billing: you are sent to a checkout or billing page run by Stripe (https://stripe.com), who take the payment. Stripe's terms are at https://stripe.com/legal and its privacy policy at https://stripe.com/privacy.

The free plan allows 30 quotes a month.
Paid plans raise that allowance, and their prices are shown on the settings screen before you choose one.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate CAD Quote Lite.
3. Open CAD Quote in the admin menu. The setup guide walks through the remaining steps:
   connect the slicing service, choose your printer, add materials and quality levels, and create the quote page.

The quote form can go anywhere on your site, and more than once.
In the block editor, add the "CAD Quote" block to a page, a post, a widget area or a template.
Anywhere else, including page builders and the classic editor, use the shortcode [cad_quote].
The form fits the space it is given, from a full-width page down to a sidebar.

== Frequently Asked Questions ==

= Which printers are supported? =

Any printer the slicing service has a profile for.
That includes Bambu Lab, Prusa, Creality, Anycubic, Elegoo, Qidi, Voron and others.

= Do I have to pay for anything? =

No.
The plugin is free, and the hosted slicing service has a free plan of 30 quotes a month.
Paid plans are there if you need more.

= Can customers change the price in their browser? =

No.
The cart stores only what the customer chose.
The price is worked out again on your server every time the cart is totalled.

= Does the stats page track my visitors? =

It records what was uploaded, quoted and ordered.
It sets no cookies, stores no IP addresses and sends nothing to any other service.

= My site runs on nginx. Are uploaded models private? =

Uploaded files are stored under long random names in their own folder.
Apache blocks that folder automatically.
nginx needs one rule added, and the settings screen tells you if yours is missing and what to add.

= What happens to my data if I delete the plugin? =

Nothing is removed unless you tick "Delete all data when the plugin is deleted" in settings first.

= What if I move to the full version? =

It uses the same settings, catalogue and orders.
Install and activate it, and this edition stands aside.

== Source code ==

The scripts and styles in `assets/build` are minified.
Their readable source is in `assets/src` inside this plugin, and `package.json` names the tools that build them.
To build them again, run `npm install` and then `npm run build` in the plugin's folder.

3D previews are drawn with three.js, under the MIT licence.
Its notice is in THIRD-PARTY-NOTICES.txt.

== Changelog ==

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

= 0.14.0 =
* 3D printing shows an estimated price straight away, marked with a ~, and swaps in the exact price as soon as it is worked out. Add to cart waits for the exact price.
* Trying different options no longer works out a new price for every one: the exact price is worked out once the customer has settled on their choices.
* Detailed models are priced a little faster.

= 0.13.0 =
* Email me this quote: a customer can save a quote, get it by email and come back to it at a price held for the days you set, with one reminder before it lapses. Saved quotes are listed on the Requests tab.
* On a phone the price and Add to cart stay in reach in a bar at the bottom of the screen.
* Many smaller fixes.

= 0.12.0 =
* Turnaround options: offer choices such as Standard, Express and Economy, each with a ready-by date and a price change.
* Models drawn in inches can be converted on the form, and models with gaps in their surface are flagged.
* Customers are told when a cart line is removed or its price has changed.
* Settings outside their limits are refused with a reason, and unsaved changes are always shown with Save and Discard.
* Many smaller fixes to the quote form, cart and admin screens.

= 0.11.2 =
* A new menu icon.

= 0.11.1 =
* A Support tab: documentation, email support, and your site's details ready to send.

= 0.11.0 =
* Bug fixes.

= 0.10.4 =
* With quote requests only, customers are no longer shown a price and cannot add a print to the cart.

= 0.10.3 =
* The setup checklist can be hidden.

= 0.10.2 =
* Bug fixes.

= 0.10.1 =
* Bug fixes.

= 0.10.0 =
* Smallest part size, strength options per printer, and round beds.
* Group printers under headings.
* Quick links to documentation and support on the Plugins screen.

= 0.9.1 =
* A tidier tab bar.

= 0.9.0 =
* First release of the free edition: instant quotes for 3D printing.
