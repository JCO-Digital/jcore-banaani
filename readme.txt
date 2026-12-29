=== JCORE Banaani ===
Contributors: jcodigital
Tags: images, media library, ai, gemini, background removal
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.2.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create and edit media library images with Google's Gemini image model.

== Description ==

JCORE Banaani adds an image editor to the media library that works from plain descriptions. Tell it what to change, or describe a new image, and Google's Gemini model (Nano Banana 3) makes it.

= Features =

* **Create and edit** – open Media → Banaani for a new image, or choose "Edit with Banaani" on an existing one.
* **One-click filters** – remove the background (real transparency), white background, blur background, enhance, and extend to a new aspect ratio.
* **Try freely** – every version is kept while you work. Go back to any of them, compare, and continue from there. Nothing reaches the media library until you save.
* **Save as new, or replace the original** – replacing keeps the image's ID, title and texts, and regenerates the thumbnails. The original is kept and can be restored.
* **Spending limit** – a daily maximum number of images for the whole site.
* **Automatic updates** – through the J&Co Digital update service.

= Good to know =

* You need your own Gemini API key with billing enabled. Google charges per image, more for larger sizes.
* Filters are generative, so fine details of the subject can change slightly.
* All generated images carry Google's invisible SynthID watermark.
* When a replacement changes the file format, for example from JPEG to a transparent PNG, the image gets a new address. Pages that link straight to the old file keep showing the old picture.
* After a replacement the original file stays on the server until you delete the image or restore the original.
* Drafts are deleted when you save or discard them, or after 48 hours without use.

= External services =

**Google Gemini API** (`https://generativelanguage.googleapis.com`), operated by Google. When a user creates or edits an image, the plugin sends the description, the image being edited and the site's API key. Requests ask Google not to store the interaction. Nothing is sent until someone generates an image. [Terms](https://ai.google.dev/gemini-api/terms), [privacy policy](https://policies.google.com/privacy).

**J&Co Digital update service** (`https://update.jcore.fi`), operated by J&Co Digital Oy. It is used to check for updates. The plugin sends its slug and installed version, and the site URL as the request's origin. No visitor or content data is involved.

= Source code =

The readable source of the built assets is published at https://github.com/JCO-Digital/jcore-banaani.

== Installation ==

1. Upload the `jcore-banaani` folder to `/wp-content/plugins/`, or install the zip from the Plugins screen.
2. Activate the plugin.
3. Create an API key in Google AI Studio and add it under Settings → JCORE Banaani, or define `JCORE_BANAANI_API_KEY` in `wp-config.php` or as an environment variable.

== Changelog ==

= 0.2.0 =

* Feature: editor - create and edit media library images with Gemini
* Maintenance: release - first public release
