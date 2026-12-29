=== LightVision 3D & AR Viewer ===
Contributors: lightvision
Tags: 3d, ar, augmented reality, glb, woocommerce
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.4.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show 3D models on your site and let customers place your products in their room with augmented reality. Block, shortcode and WooCommerce.

== Description ==

Upload a .glb file, add the block and your visitors can rotate and zoom the product. On a phone they tap one button and see it in their own room, at real size.

* **Works on iPhone and Android.** AR uses the phone's built-in viewers (Quick Look on iOS, Scene Viewer or WebXR on Android). No app to install.
* **iPhone file made for you.** Upload only a .glb. The .usdz file Apple needs is created automatically in the browser. You can still upload your own.
* **Block and shortcode.** "3D & AR Viewer" block with a live preview in the editor, or `[lv3d src="…/chair.glb"]` anywhere.
* **WooCommerce.** A "3D model & AR" box in the product editor. Show the viewer below the product images, below the add to cart button or in a separate tab.
* **Fast.** The 3D library loads only on pages that show a model. A poster image is shown while the model loads.
* **Private.** No account, no tracking, no cookies, no external requests. Everything, including the decoders for compressed (Draco, KTX2) models, is served from your own site.
* **Upload any common 3D format.** "Upload 3D model" in the block and in the WooCommerce box takes GLB, FBX, OBJ (with MTL), 3DS, STL, DAE and glTF, or a ZIP with any of them, and turns it into one .glb in a window over the editor. Drop the textures with the model or one ZIP; missing textures can be added afterwards. The same converter is in Media → Convert 3D model. It fixes the unit and the up axis, puts the model on the floor for AR, shows the real size in cm and saves the .glb and a poster image to the Media Library. It runs in your browser.
* **Desktop visitors** get a "See it in AR on your phone" button that gives them the page link to open on a phone.

= Shortcode =

`[lv3d src="https://example.com/wp-content/uploads/chair.glb" poster="https://example.com/wp-content/uploads/chair.jpg" height="500px"]`

Attributes: `src` (required, URL or Media Library ID), `ios` (.usdz), `poster`, `alt`, `ar`, `auto_rotate`, `controls` (1 or 0), `height` (480px, 60vh…), `background` (hex or transparent), `shadow` (0 to 2), `exposure` (0.1 to 3), `ar_text`.

= Need a product configurator? =

This plugin shows one model. If your customers should choose colours, materials and sizes and see the price change as they click, LightVision builds full 3D product configurators with AR, an enquiry form and a sales panel. [See examples](https://lightvision.pl/en/3d-product-configurator/).

== Installation ==

1. Install and activate the plugin.
2. Upload a .glb model in Media → Add New.
3. Add the "3D & AR Viewer" block to a page, or open a WooCommerce product and choose the model in the "3D model & AR" box.
4. Optional: change the defaults in Settings → 3D & AR Viewer.

== Frequently Asked Questions ==

= Which file formats are supported? =

The viewer shows GLB (recommended) and glTF, and uses USDZ for iPhone AR. "Upload 3D model" also takes FBX, OBJ (with MTL), 3DS, STL and DAE, or a ZIP with the model and its textures, and turns them into a .glb. SketchUp, CAD, 3ds Max and Blender files have to be exported from their own program first; the converter tells you how.

= How big can the model be? =

Keep it under 5 to 10 MB for a good experience on phones. Compress textures and reduce polygons before uploading.

= Why don't I see the AR button on my computer? =

AR needs a phone or tablet camera. On a computer the plugin shows a "See it in AR on your phone" button instead.

= Does the plugin add a link to your site? =

Only if you turn it on in Settings. It is off by default.

= Does it send data anywhere? =

No. The 3D library (Google model-viewer) and the decoders for compressed models (Draco, Basis/KTX2) are bundled with the plugin and served from your site. The converter runs in your browser and saves the result only to your own Media Library.

= Is it available in my language? =

Translations come from translate.wordpress.org; you are welcome to help translate the plugin there.

== Screenshots ==

1. The viewer on a WooCommerce product page.
2. On phones and tablets, one tap places the product in the room (AR).
3. The block in the editor: model, poster and optional iPhone file.
4. Settings: defaults for every viewer.

== Changelog ==

= 0.4.4 =
* Updated three.js to 0.187.0.
* Translations now come from translate.wordpress.org.

= 0.4.3 =
* Notes for translators on the converter messages with numbers.

= 0.4.2 =
* Links to LightVision open the page in the site language (Polish sites get the Polish page). The 3D modelling links go straight to the 3D models section.

= 0.4.1 =
* The "Upload 3D model" window shows a short line about LightVision's 3D modelling service, and the full note when a file cannot be read here (SketchUp, CAD, 3ds Max, Blender).

= 0.4.0 =
* New: "Upload 3D model" in the block (placeholder, sidebar and Replace model menu) and in the WooCommerce box. Any supported format or a ZIP is converted in a window over the editor and set as the model, together with a poster image. You can also drop the file straight onto the empty block.
* New: "Add missing textures" button, or drop them on the converter: the model loads again with them and keeps the unit you chose.
* A ready .glb is uploaded without changes, so compression and extensions in it are kept.
* Clearer drop area: which formats work, how to add textures and how to make a ZIP on Windows and Mac.

= 0.3.1 =
* Fix: FBX models from Blender and 3ds Max no longer turn white in the converter (emissive colour with strength 0 was exported as full glow).
* Fix: textured FBX and 3DS models are no longer darkened by the exporter's default grey colour.
* OBJ and 3DS: a normal map saved as "bump" is kept as a normal map when its file name says so.

= 0.3.0 =
* Polish translation included.
* Decoders for compressed models (Draco, Basis/KTX2) are bundled and served from your site instead of Google's CDN.

= 0.2.0 =
* New: Media → Convert 3D model. FBX, OBJ + MTL, 3DS, STL, DAE and glTF (+ textures or a ZIP) to .glb, with unit and up-axis fix, size check in cm and a poster image. Links to it in the uploader, the block and the WooCommerce box.
* SketchUp, CAD, 3ds Max and Blender files get export instructions instead of an error.

= 0.1.1 =
* The "See it in AR on your phone" button on desktops now sits in the corner of the viewer. The link box closes on a click outside or Escape.

= 0.1.0 =
* First version: block, shortcode, WooCommerce product viewer, AR on iOS and Android, settings page.

== Third-party libraries ==

* three.js 0.187.0 (core, FBX, OBJ, MTL, 3DS, STL, Collada, glTF loaders, glTF exporter, fflate), MIT License, https://github.com/mrdoob/three.js (assets/vendor/three, license in assets/vendor/three/LICENSE.txt). Loaded only when the converter is used in the admin.
* model-viewer 4.0.0 by Google, Apache License 2.0, https://github.com/google/model-viewer (assets/vendor, license in assets/vendor/model-viewer-LICENSE.txt).
* Draco 1.5.6 decoder by Google, Apache License 2.0, https://github.com/google/draco (assets/vendor/draco).
* Basis Universal transcoder by Binomial, Apache License 2.0, https://github.com/BinomialLLC/basis_universal (assets/vendor/basis), the 2021-04-15 build that model-viewer uses.
