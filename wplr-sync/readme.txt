=== Photo Engine (Media Organizer & Lightroom) ===
Contributors: TigrouMeow
Tags: lightroom, sync, export, image, manager
Donate link: https://www.patreon.com/meowapps
License: GPLv3
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 6.6.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Organize your photos in folders and collections. Synchronize with Lightroom. Make your life easier! :)

== Description ==

**Media Organizer**. You can now organize your photos in folders and collections. From those collections, you will be able to create galleries easily, without the need of a specific plugin.

**Synchronize with Lightroom**. Upload and keep your photos, collections, keywords and metadata synchronized with WordPress. Then, for instance, modifying your photos, their quality, or changing your watermark on all of them at once will be easy!

Learn more about it all here: [Photo Engine](https://meowapps.com/wplr-sync/).

=== Media Organizer ===

You can use attributes (collections='...', keywords='...') in the standard WP Gallery shortcode to link your galleries to your collections and keywords. No need to own a specific plugin or anything, it works naturally with WordPress. The [Meow Gallery](https://wordpress.org/plugins/meow-gallery/) and the [Meow Lightbox](https://wordpress.org/plugins/meow-lightbox/) are recommended to enhance your galleries with better layouts and options. They can directly get your collections.

=== Synchronize with Lightroom ===

If your plan is to synchronize Lightroom with WordPress, you will also need the WP/LR Sync Plugin for Lightroom. Please have a look at the official website of [Photo Engine](https://meowapps.com/wplr-sync/) for more information.

[youtube https://www.youtube.com/watch?v=2IHPO4iQ588]

Do you have many photos in your WordPress already and they are not linked with your Lightroom? No problem, Photo Engine can do that too. Using EXIF and image perceptual analysis, the plugin will help you linking them through a process call Total Synchronization or you can do it manually. The process is explained here: [Total Synchronization](https://meowapps.com/wplr-sync/tutorial/).

You are using a certain photo everywhere but you now have a better one? From Lightroom, you can swap one photo to another and this will be replicated automatically on your WordPress. You have nothing else to do. The module is called "Switch Photos" in Lightroom.

=== Support for Themes and Plugins ===

If you are using specific gallery plugins or photography themes, Photo Engine can bring all the power of Lightroom to them, magically, seamlessly. You will be free to choose the theme or gallery plugin you like the best and even switch between them. With the Mappings (in the settings), your collections become posts, pages, or items of your portfolio, with their photos, and your folders and keywords become categories or tags. They can write the galleries the way your theme expects them. Photo Engine can also be extended by other plugins, to support more specific themes and plugins.

=== API & External Apps ===

There is an external API available through Photo Engine that iPhone, Android developers or anybody else can use to make apps. There is one available for iPhone, you can search for it on the iTunes Store (it is not free, and not made by Meow Apps).

=== Unique & Powerful Plugin ===

I am myself an user of this plugin and even though it is the only one, I want to make it better every day. If you have issues, frustrations, or anything to say, contact me. I will work hard to make it even more awesome.

Languages: English, Spanish (by [Nahuai Badiola](https://nbadiola.com)). If you want to translate the plugin in another language, please contact me :)

== Installation ==

1. Upload `wplr-sync` to the `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Install the Lightroom plugin from [here](https://meowapps.com/products/wplr-sync/).
4. Synchronize everything :)

== Upgrade Notice ==

Replace all the files. Nothing else to do.

== Frequently Asked Questions ==

Official FAQ is [here](https://meowapps.com/wplr-sync/issues/).

== Changelog ==

= 6.6.6 (2026/12/29) =
* Fix: Public API: Removed the PHP notices on PHP 8.2 and newer.
* Fix: Collections: Media windows no longer show all the photos when Media Library Assistant is active.
* Fix: Galleries converted to a Meow Gallery block now update when their photos change in Lightroom (thanks Mariano).

= 6.6.5 (2026/12/23) =
* Fix: Security: The QR code is now drawn locally, so the site address and its API token are no longer sent to an outside service.
* Fix: Security: Moved the debug log to a secret address, limited Resync, Reset, Clean and Repair to users with settings access, and removed the settings from the admin page source.
* Add: Mappings: create posts, pages, categories and tags from Lightroom collections, folders and keywords, with a live example (from Theme Assistant, existing mappings kept).
* Update: Organizer redesigned: all photos of a collection at once, drag and drop, big view with captions, undo, and new photos and titles appearing without reload.
* Update: Collections redesigned in the Media Library and media windows, and they keep the order of the photos.
* Update: Settings and header redesigned, with examples of what the options do.
* Update: Organizer and collections in media windows are on by default on new sites.
* Update: Minimum WordPress version raised to 6.2, and the old screens removed, whose scripts loaded on every admin page.
* Update: Tidier dashboard, clear message when the error log can't be read, and links to the plugin's own page.
* Fix: Deleting a photo, a collection or a folder could erase another image, all the ignored photos, or stop after 100 collections.
* Fix: Dates of photos published again from Lightroom could be hours in the future.
* Fix: Photos left a collection when dropped on it again, folders disappeared when moved inside themselves, and backslashes were lost in titles and captions.
* Fix: Extensions: Reset and Lightroom deletions removed categories and tags still in use, Resync added photos before their collections, Reset left folders and keywords behind.
* Fix: Keywords tab unlinked all keywords of a photo when only one was deleted.
* Fix: Mappings: galleries called broken by the block editor, a post revision per photo, and missing tags, categories and parent pages from earlier syncs.
* Fix: Publishing from Lightroom failed on new sites until Repair DB was clicked.

= 6.6.4 (2026/12/12) =
* Fix: Security: The Lightroom user info call now returns only the ID, login and display name instead of the whole user record.
* Add: Keep File Names setting (Off to 10 px) so thumbnails re-synced from Lightroom keep their file names when their size changes by a pixel or two, avoiding broken images in posts.
* Add: Copy button for the token in the settings.
* Update: New Meow Apps dashboard.
* Update: Folder galleries and recursive collections now include the collections of all sub-folders.
* Fix: Tokens pasted with spaces or invisible characters were refused.
* Fix: Collections with the same name in different parents were getting wrong IDs.
* 🎵 Discuss with others about Wplr Sync on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/wplr-sync/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 6.6.3 (2026/11/10) =
* Fix: Security: Deleting a folder or gallery from the dashboard now requires Editor rights.
* Update: Synced the common library.

= 6.6.2 (2026/11/06) =
* Fix: Security: Deleting a gallery or folder now only removes photos you have permission to delete (reported by Aabideen Bangash via WPScan).
* Fix: Security: A Lightroom ID already linked to another user's photo can no longer be reused (reported by Aabideen Bangash via WPScan).
* Fix: Security: Keyword names are now sanitized and escaped on output (reported by Aabideen Bangash via WPScan).

= 6.6.1 (2026/11/03) =
* Add: New Meow Apps dashboard with plugin status, health checks and speed tester.
* Update: Synced the shared Meow Apps common code used by the admin screens.

= 6.6.0 (2026/10/24) =
* Fix: Security: Editing a photo's title, caption or alt text now checks your permissions on that photo (reported by Mahammad Mammadov via WPScan).
* Fix: Media names with quotes or special characters are no longer shown double-escaped.
* Fix: The pager now works correctly in the folder view.
* Fix: The media list now refreshes properly after an update.
* Update: The public API option is now off by default; existing settings are kept.
* Update: Reworded some labels and descriptions in the settings.

= 6.5.9 (2026/10/22) =
* Update: The License tab now explains Pro to free users and invites Pro buyers to activate their license.
* Update: The Free badge and logo in the plugin header now link to the Pro page.

= 6.5.8 (2026/10/19) =
* Fix: Security: Renaming a gallery or folder now sanitizes the name the same way creating one does (reported by Mahammad Mammadov via WPScan).
* Fix: Security: Linking, unlinking or deleting a photo now checks your permissions on that photo (reported by Mahammad Mammadov via WPScan).
* Fix: Users who cannot upload files no longer receive a Lightroom sync token in their admin pages.

= 6.5.7 (2026/10/10) =
* Fix: Security: The Lightroom sync API now requires a user who can upload files and checks their rights on every photo it edits, links or deletes.
* Fix: Security: Lightroom sync tokens are now unguessable and repeated failed attempts are blocked.
* 🎵 Discuss with others about Wplr Sync on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/wplr-sync/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 6.5.6 (2026/09/26) =
* Add: New `linkinfo_bulk` API method to fetch link info for several media items in one call.
* Update: Repair DB now also checks primary keys and individual table columns, not just missing tables.
* Update: Repair DB results are shown in a modal instead of a browser alert, with clearer error messages.
* Update: The license screen now explains what actually went wrong instead of showing a generic error.
* Update: Refreshed the dashboard screen.
* Fix: A server that cannot reach the license server no longer hangs the admin.
* Fix: Added error handling when linking media and synchronizing the database so failures are reported instead of silently breaking.
* Fix: Term repair no longer errors when a taxonomy term is missing.

= 6.5.5 (2026/08/17) =
* Update: Minimum required PHP version is now 8.1.
* Update: Reworked the dashboard with a plugin board, a shorter speed test and an AI site analysis.
* Fix: Dragging media now flags the hovered target and no longer wipes the current view.
* Add: Warning message when dragging items to a folder in the Organizer.
* Update: Increased the priority of the handleRequest action in the WPLR Sync API constructor.

= 6.5.4 (2026/07/30) =
* Add: WPLR token setting with a regeneration option in the settings screen.
* Add: Public API auth token regeneration with an input field next to the QR code.
* Update: Reorder the settings screen.
* Add: WPLR filter now appears natively in the media library modal.
* Fix: Type check for GD image resources when hashing images.
* 🎵 Discuss with others about Wplr Sync on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/wplr-sync/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 6.5.3 (2026/05/07) =
* Add: Folder view in Organizer.
* 🎵 Discuss with others about Wplr Sync on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/wplr-sync/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 6.5.2 (2026/04/25) =
* Fix: Properly handle keyword sync when the option is disabled.

= 6.5.1 (2026/04/15) =
* Fix: Fixed hidden media toolbar on Safari.
* Fix: Ensure media tags are properly synced even when deleted during updates.
* Update: Improve authentication error handling and add a new filter for arguments in the sync API.

= 6.5.0 (2026/02/25) =
* Fix: Validate file types before syncing in the Lightroom Sync API.
* Add: Enable drag-and-drop reordering of photos within the same collection.
* Update: Improve gallery shortcode indicators in folders and collections.
* 🎵 Discuss with others about Wplr Sync on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/wplr-sync/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 6.4.9 (2026/01/27) =
* Fix: Prevent errors by checking if AttachmentFilters exists before adding the taxonomy.
* Fix: Improve hidden filter behavior.
* Update: Improve error handling for logging and metadata generation.
* Fix: Hotfix undefined call to onSelectFilter to avoid errors when selecting filters.

= 6.4.8 (2025/12/03) =
* Fix: Resolved a useEffect re-render loop in the Media Organizer.
* Fix: Corrected an array offset warning in admin debug mode.
* Fix: Added error handling for PHasher to prevent crashes when processing invalid images.
* 🎵 Discuss with others about Wplr Sync on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/wplr-sync/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 6.4.7 (2025/11/13) =
* Update: Upgraded to MeowKit.
* Fix: Corrected display issues.

= 6.4.6 (2025/09/29) =
* Update: Validation checks to ensure collections are properly synchronized.

= 6.4.5 (2025/08/27) =
* Fix: Corrected typos.
* Updated: A better shortcode.

= 6.4.4 (2025/07/23) =
* Update: Replaced deprecated Google Charts QR code generator with QRServer.
* Fix: Enhanced database checks.
* Update: Refreshed and optimized common libraries.

= 6.4.3 (2024/10/17) =
* Update: Added AVIF in valid mime types. 
* Info: This plugin is alive thanks to you! So if you have one minute, please give it a good review [here](https://wordpress.org/support/plugin/wplr-sync/reviews/?rate=5#new-post). Thank you :)

= 6.4.1 (2024/08/24) =
* Fix: Minor security issues related to wplrsync_link and wplrsync_unlink.
* Update: Removed dependency from WordPress scripts.
* Update: Lighter common libs.

= 6.4.0 (2024/06/03) =
* Update: Code cleaning and optimization.
* Update: Latest NekoUI and common libs.

= 6.3.3 (2024/04/27) =
* Update: Consolidated multiple useSWR hooks into a single useSWR for fetching media, improving efficiency and maintainability.
* Update: Applied security patches to enhance system protection.

= 6.3.1 (2023/12/25) =
* Add: Integration with Meow Collections (in the Meow Gallery).

= 6.3.0 (2023/12/15) =
* Fix: Issues with some modals in the UI.

= 6.2.8 (2023/09/08) =
* Fix: Compatibility with PHP 8.2.8.

= 6.2.7 (2023/08/29) =
* Fix: Avoid turning off the REST API Cache in Litespeed.

= 6.2.6 (2023/07/21) =
* Fix: Vulnerability: [Patchstack](https://patchstack.com/database/vulnerability/wplr-sync/wordpress-photo-engine-plugin-6-2-5-insecure-direct-object-references-idor).
* Fix: Consolidate screen was not working properly.

= 6.2.5 (2023/07/08) =
* Fix: There were some UI issues with checkboxes.

= 6.2.4 (2023/04/23) =
* Update: Fresh UI framework.
* Fix: Media entries were limited to 1,000 through the API.

= 6.2.3 (2023/01/15) =
* Fix: The Meow Apps Dashboard was blank.

= 6.2.2 (2022/09/11) =
* Add: The function get_media_from_collection() now also handles 'limit' and 'offset' parameters.

= 6.2.1 (2022/08/16) =
* Add: The archive page for the Keywords taxonomy now return the related media items.

= 6.2.0 (2022/07/24) =
* Fix: Could not re-order the content in a collection.

= 6.1.9 (2022/06/09) =
* Update: The token can be generated without using the Generate Token button (which seems not to work in rare case), but simply by clicking on Update Profile.
* Fix: There was an issue in the Organizer (the paging in the collections was not working).

= 6.1.7 (2022/02/20) =
* Fix: Crash if apply_collection_order_by was applied to a collection without anything in it.
* Update: Photos are selectable with CTRL instead of SHIFT. Shift is for choosing a range of photos instead.
* Add: Added the delete button to the header when selecting the folder.

= 6.1.5 (2021/12/07) =
* Fix: Little issues in the admin dashboard.

= 6.1.3 (2021/10/22) =
* Fix: The browser attachs better to the modals.
* Fix: Increased security.
* Update: Bigger thumbnails for consolidation.

= 6.1.1 =
* Add: When Taken Date is used, we can still override the Upload Folder to use the Upload Date (new option).
* Update: Refreshed common admin, enhanced UI.

= 6.1.0 =
* Fix: The Total Sync module was not working.

= 6.0.9 =
* Fix: The photos will be now uploaded to a YYYY/MM folder that is relative to their Taken Date (if the option is checked in the settings).
* Update: Tiny enhancements to the UI.

= 6.0.8 =
* Fix: The browser on the left side was breaking in some rare cases.
* Fix: Removed a comma that causes issues for a very specific version of PHP.

= 6.0.7 =
* For those who are having issues with LR collections not showing up in the Organizer, please use the 'Clean DB' button in 'Extensions & Debug'.

= 6.0.6 =
* The order wasn't applied properly in the Organizer (remember, order is done only through LR for this).
* Removed a few issues related to the DB and the way I was using arrays.
* The way the browser is added is now different, might be cleaner this way.

= 6.0.5 =
* Update: Lot of small (but important) fixes and enhancements.

= 6.0.3 =
* Update: Photo Engine is now using the Neko UI, a much better new UI. 
* Update: Everything has been moved under the Meow Apps menu.
* Add: Media Organizer and Media Browser (this is beta, please try it).
* Fix: The Avoid Double Processing wasn't working the first sync, only after that.
* Update: When a resync is being made on a media, the internal version is also updated. That is used by the Perfect Images plugin, and allows refreshing CDNs.
* Added an option to disable the Image Treshold (highly recommended to check it).

= 5.1.8 =
* Update: Optimized the files and the plugin is now a bit lighter.
* Fix: Simplified an expression, fixed a few variables which are used for debugging.
* Info: There has been no (discovered) bugs in WP/LR Sync for the past 4 months, so... champagne!

= 5.1.7 =
* Add: Filters for checking file existence.
* Update: Admin enhancements.

= 5.1.6 =
* Fix: "Avoid Double Processing" wasn't working well, now it should be better (but still beta, so use with caution).
* Fix: Remove some useless logging.

= 5.1.5 =
* Add: New parameter for shortcode: wplr-keywords-and (all the keywords need to be present the media entry to be displayed).
* Update: Avoid removing quotes from the keywords.
* Update: Removing keywords, folders or collections through the Galleries menu in now more convenient.

= 5.1.4 =
* Add: wplr_calculate_pHash filter, for the developers interested in adding their own way to match photos using Total Sync.
* Fix: The variable used for the version number wasn't properly named.

= 5.1.3 =
* Update: i18n fixes.

= 5.1.2 =
* Update: Admin refreshed to 2.4.
* Add: When the gallery icon is clicked in the Media Library Explorer, the Gallery shortcode is displayed.

= 5.1.0 =
* Fix: Fixed the Explorer which could interfere with some page builders.
* Add: The constant DOING_WPLR_REQUEST is now set when the WP/LR Sync API is running (for developers). 

= 5.0.8 =
* Fix: The warning message about WP/LR Sync was reset by caching/cleaning solutions.
* Add: Detect potential issues with NinjaFirewall.

= 5.0.6 =
* Add: New 'Catch Errors' option. Can be useful if you are not able to fix the errors (coming from other plugins or your theme) happening on your install, but really would like to be able to use WP/LR Sync anyway.

= 5.0.3 =
* Fix: Use the PHP function to move uploaded files, that helps in some cases.
* Fix: Better handling of errors.
* Add: New 'Troubleshooting' section in the WP/LR Sync Settings, to detect potential issues.

= 5.0.2 =
* Fix: Better handling for the ones using the Theme Assistant plugin.
* Info: Have a look below at the changes of the Version 5.0.0 if you didn't update to the 5+ version yet.

= 5.0.0 =
* Info: There is a huge update! The plugin on the Lightroom needs to be also updated. Please check this page: [Update to WP/LR Sync 5.0](https://meowapps.com/wplr-sync-5-0/).
* Add: New protocol, and the old XML/RPC and REST ones were removed.
* Add: Better order options through the API.
* Update: Explorer enhanced, many will love it.
* Update: Login through token only, no more user/password to avoid security issues and to simplify the process.

= 4.4.9 =
* Fix: Rare case. The mime_content_type was set to nothing for PHP versions prior to 5.3.0 (and without the PECL extension).

= 4.4.8 =
* Fix: If the function mime_content_type does not exist on the user install, gets the mime type depending on the file extension.
* Update: The re-order process was rewritten and is now much, much faster than before. The Theme Assistant also needs to be updated if you are using it.

= 4.4.4 =
* Add: Explorer mode has been added. It is added dynamically to the Media Library and the Add or Edit Media modals in the Editor. It's lighter than RML but it doesn't replace it in terms of features. It will be kept simple and straightforward. Please check the Settings.

= 4.4.0 =
* Info: This is a big update. We are working hard on WP/LR Sync to take it to the next level. Faster, easier to use, with better extensions. Please review the plugin if you like it, that motivates us a lot :)
* Info: The Post Types extension and the RML extension has been deprecated, and moved to the WordPress repository with better names. If you were using those, follow the procedure that will be displayed in your WordPress admin.
* Update: Better layout in the admin, re-structrured the menus.
* Update: Beter error handling.
* Fix: Mime type was always the same.

= 3.3.9 =
* Fix: Issue with re-sync for Description meta.
* Fix: Compatibility with PHP 7.2.

= 3.3.6 =
* Update: Just make sure that the RML extension loads with the latest version of RML (4.0.0).
* Info: For the last 10 months, the plugin had no bugs! I will be able to push new features now that everything is perfectly stable.

= 3.3.5 =
* Update: Better display of the root folder for Real Media Library.
* Update: If no Custom Order for Galleries, use the Media Upload Date.

= 3.3.4 =
* Fix: MLA couldn't update the ALT.
* Update: Post Types creates the collection again if it was deleted by mistake.
* Update: Better deletion process for collections and keywords in the admin.

= 3.3.1 =
* Fix: Make sure all the OB buffering are done by the end of the REST calls.

= 3.2.9 =
* Fix: Delete in the Collections & Tags shouldn't redirect to the Debugging page.
* Add: We can see which post is synchronized through the Post Types extension.
* Fix: Don't use OB if there is already a OB process.
* Add: More logging when needed.

= 3.2.6 =
* Add: The attributes (collections, keywords) for the [gallery] shortcode supports the standard WP shortcode as well. You can now keep everything updated so easily! Please also have a look at the Meow Gallery plugin.
* Fix: Tiny fix in the Post Types Extension.
* Fix: Custom Order for WP Gallery.

= 3.2.2 =
* Add: Collections & Keywords screen in the menu. Please check it and tell me what you think about it.
* Add: Shortcode [gallery collections="1,2"] and [gallery keywords="1,2"] to display your images based on your collections or keywords easily. This also requires the Meow Gallery plugin.
* Add: Advanced error catching to avoid warnings and errors from other plugins to impact WP/LR Sync processes.
* Fix: Order in Galleries.

= 3.1.3 =
* Add: Plugin is now translatable.

= 3.1.0 =
* Add: Keywords Hierarchy available in the Debugging Tools.
* Fix: Better handling of the keywords from Lightroom to WordPress.
* Info: Check for the latest LR Plugin 3.0.8 in the Meow Apps Store (https://store.meowapps.com/), keywords management has been improved.

For older releases, see [changelog.txt](https://plugins.svn.wordpress.org/wplr-sync/trunk/changelog.txt).

== Screenshots ==

1. The Organizer: all your photos in folders and collections, whether they come from Lightroom or were added on your site.
2. The home of the Organizer: what just arrived from Lightroom, then all your collections with their covers.
3. Open a photo big to check it, and write its title, caption and alternative text right there.
4. Select a few photos, and drag them to a collection of your site. A photo can be in as many collections as you like.
5. Your collections are in the media windows of WordPress too: pick one, and put all its photos in a gallery.
6. Mappings: the collections you publish from Lightroom become pages, posts or items of your portfolio, with a live example.
7. Keywords come from Lightroom with your photos, and each one can be a gallery which is always up to date.
8. In Lightroom, with the WP/LR Sync plugin: put your photos in collections, and publish them to your site.
