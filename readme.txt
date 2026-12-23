=== EO SEO ===
Contributors: eoxia
Tags: seo, meta description, sitemap, redirections, schema
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A complete and lightweight SEO plugin: metadata, per-page SEO indicator, indexing, structured data, redirections and 404 log.

== Description ==

EO SEO covers every important part of SEO without turning into a maze of settings. It relies on the WordPress APIs first (document title, robots, canonical, native sitemaps, virtual robots.txt) and adds nothing to the front but the tags search engines read: no script and no style for visitors.

= Metadata =

* SEO title, meta description, focus keyphrase, noindex, canonical URL and social sharing (Open Graph, X cards) for every content and term.
* Title and description templates per post type, taxonomy and archive, with variables (%title%, %sitename%, %sep%, %excerpt%, %term%, %page%…).
* Default sharing image.
* An "EO SEO" panel in the block editor, below the content or in the sidebar, as you prefer: Google preview, character counters, indicator and checks. A colored badge in the top bar opens it. Classic editor and term screens get an SEO box.

= Per-page SEO indicator =

A red, orange or green badge in the editor and in the content lists ("9/12 points OK"), with the points to fix: title and description (length, duplicates), focus keyphrase (title, address, introduction, competing pages), content length, headings, alternative texts, internal links, orphan pages, broken internal links, and a light readability review valid in every language (long sentences and paragraphs, text without subheadings). Advice covers the share of the keyphrase in the text, the H2 headings, the images and the number of links.

The checks are sorted into Google recommendations, good practices, readability and advice: advice is shown but never lowers the score. The badge is green from 80% of the points, red as soon as there is a serious error (empty page, duplicate title…), and a focus keyphrase is needed to reach green. No text is asked of the pages that show a list or a tool of the site (news, shop, cart, account). Categories, tags and other terms get their own indicator (thin archive, no introduction, no meta description, duplicate title). Checks that depend on other contents (duplicates, orphan pages) are refreshed by a scan of the site, every night and a few minutes after a change.

On the site itself, logged-in editors see the badge of the current page in the admin bar, with the points to fix.

= Indexing =

* Choose which post types and taxonomies search engines see; it drives noindex and the sitemap.
* WordPress sitemap without noindex contents, with the date of last modification.
* Virtual robots.txt rules. No file is ever written on the server. When an old physical robots.txt blocks them, one click brings back the one of WordPress, after a copy.
* Contents in noindex can be left out of the lists of the site (blog, categories, archives, internal search).
* Internal search and date archives in noindex, attachment pages redirected to the file, optional cleanup of the head and feeds.
* Verification of the site for Google Search Console, Bing Webmaster Tools, Ahrefs, Pinterest, Facebook, Yandex and Baidu.

= Structured data =

One JSON-LD graph: website, organization, local business or person (logo, address, phone, social profiles), web page, article and breadcrumbs. A "Breadcrumbs" block is included. Developers can extend the graph with the `eo_seo_schema_graph` filter.

= Redirections and 404 errors =

* 301, 302 and 410 redirections, created by hand, from the 404 log or by CSV import (the key tool of a redesign).
* No redirection chains.
* Automatic redirection when the address of a published content changes, sub-pages included.
* 404 log with one row per address, without any IP address; vulnerability probes are filtered out. Addresses are handled one by one or in batch: redirected to the suggested content, marked as handled, ignored for good or deleted.

= Dashboard =

A review of the whole site with a link to fix each point: settings (visibility, permalinks, HTTPS, site icon, identity), indexing (robots.txt, sitemap, redirection from http to https and between the addresses with and without www, HTML of the home page, chains of redirections, H1 headings of the templates), contents and terms by indicator level, 404 errors to handle, hidden contents, date of the last post and images without alternative text.

With Site Kit by Google and the agreement of an administrator, the dashboard also shows the speed of the home page (PageSpeed Insights): score, figures of the real visitors and of a simulated visit, on mobile and on computer.

= Periodic report =

Every week, month or quarter, as you choose, a report brings together the Search Console figures against the period before, the Analytics figures, the actions made on the site (SEO fields changed, proposals applied, redirections, 404 errors handled) and the state of the contents. It is kept in EO SEO › Reports and sent by email to the people of your choice. Off by default; a report can also be written on demand.

= Alternative texts =

The images without alternative text are listed in the media library, where the text is typed in place. When the text of an image is empty in a content but filled in the media library, visitors and search engines get the one of the media library; the content itself is not changed. A decorative image can be marked as such: its text stays empty and it is no longer reported.

= Works with EO Tools =

EO SEO registers abilities (WordPress Abilities API) that the AI connected to EO Tools uses to audit the site and propose changes. The AI never changes a published content: it writes directly the SEO fields of drafts only. For published contents, terms and redirections it sends proposals, which a person reviews in EO SEO › Proposals (before and after, applied one by one or in batch). A new proposal for the same item replaces the one still waiting. A proposal whose value changed in the meantime is flagged, and proposals expire after 30 days. An administrator can also let it change the EO SEO settings, which apply at once: every old value is kept in EO SEO › Settings › Tools, and this tool can be turned off in EO Tools. When the site is connected to Search Console, the AI also reads the figures and the opportunities (clicks, searches, positions), to propose for example a new title for a page that is seen but not clicked.

EO SEO works without EO Tools: these abilities are simply not used.

= Other SEO plugins =

When Yoast SEO, SEOKEY, Rank Math, SEOPress, All in One SEO or The SEO Framework is active, EO SEO outputs nothing on the front and hides its editor panel to avoid duplicates. Redirections and the 404 log keep working.

= Google Search Console =

Connect the site to your Google account from Settings › Webmaster tools, with a Google Cloud client of your own (a step-by-step guide is shown). EO SEO then finds the Search Console property of the site, or verifies and adds the site for you, sends the sitemap and shows the clicks, impressions, click-through rate and average position of the site. The sitemap can be sent again in one click, and its state at Google (last reading, errors) is shown. When Google withdraws the access, administrators are told in the administration and by one email, which can be turned off.

= Google Analytics, through Site Kit =

When Google's Site Kit plugin is active with Analytics connected, an administrator can let EO SEO read its figures (Settings › Webmaster tools). The dashboard and the editor then show what the visitors from the search engines do once on the site: visits, engaged visits, average duration and key events. EO SEO never connects to Analytics itself, and copies totals by page only, without any data about the visitors.

= Privacy =

EO SEO stores no IP address. Without the Google connection, it makes no request to any external service: the only requests are to the site itself, to check the home page and the redirection from http to https.

= External services =

**Google (OAuth, Search Console API, Site Verification API).** Used only after an administrator saves a Google Cloud client and clicks "Connect with Google" in Settings › Webmaster tools. EO SEO then sends to Google: the client ID and secret, the authorization and refresh tokens, the address of the site and of its sitemap, and the search analytics queries (dates, pages). The tokens and the client secret are stored encrypted in the database of the site. "Disconnect" revokes the access at Google. 

**Google Analytics (Data API), through Site Kit.** Used only after an administrator clicks "Use the Analytics figures". EO SEO asks the Site Kit plugin installed on the site, which sends the request to Google (dates, metrics, landing pages) with its own connection, at most once a day. "Stop using them" ends it and deletes the copy.

**PageSpeed Insights, through Site Kit.** Used only after an administrator clicks "Measure the speed" on the dashboard. EO SEO asks Site Kit, which sends the address of the home page to Google with its own connection, on demand and at most once a week on its own. "Stop measuring" ends it and deletes the measures.

Google [Terms of Service](https://policies.google.com/terms), [Privacy Policy](https://policies.google.com/privacy), [Google API Services User Data Policy](https://developers.google.com/terms/api-services-user-data-policy).

= Multisite =

EO SEO works on multisite networks: each site has its own settings, redirections and 404 log.

== Installation ==

1. Install and activate the plugin.
2. Open EO SEO › Dashboard and follow the points to fix.
3. Review the templates in EO SEO › Settings.

== Frequently Asked Questions ==

= Does EO SEO write a robots.txt or .htaccess file? =

No. robots.txt stays virtual, generated by WordPress. If a physical robots.txt file exists, the dashboard reports it, and an administrator can delete it from Settings › Indexing: its content is kept in the settings.

= What happens to my data when I delete the plugin? =

It is kept, unless you check "Delete all EO SEO data" in EO SEO › Settings › Tools. Your contents are never deleted.

= Can I use EO SEO with Yoast SEO or another SEO plugin? =

Yes, but not both on the front: while another SEO plugin is active, EO SEO prints no tag and hides its editor panel, so that nothing is duplicated. Its redirections and its 404 log keep working. An import from Yoast SEO and SEOKEY is planned.

= Does the AI change my site on its own? =

It never changes your contents online: with EO Tools, the AI reads the audits and prepares changes, which wait for a person to apply them. It writes directly the SEO fields of drafts and, for an administrator, the settings of EO SEO, with a log of the old values. Each of these tools can be turned off in EO Tools.

= Which languages does the readability review support? =

All the languages that separate words with spaces. It only measures the length of sentences, paragraphs and sections, which does not depend on the language.

== Screenshots ==

1. The SEO dashboard: the review of the whole site, with a link to fix each point.
2. The EO SEO sidebar in the block editor: indicator, Google preview and SEO fields.
3. On the site, the badge of the current page in the admin bar, with the points to fix.
4. The proposals of the AI, applied by a person.
5. Redirections, with CSV import and export.
6. The 404 log, with the redirection of each address in one click.
7. The settings: title and description templates with variables.

== Changelog ==

= 1.0.0 =
First public version.

* SEO title, meta description, focus keyphrase and social sharing for every content and term, with templates and variables.
* Red, orange or green indicator with the points to fix, in the editor, in the lists and in the admin bar.
* Choice of what search engines see, sitemap, robots.txt rules, structured data and breadcrumbs block.
* 301, 302 and 410 redirections, CSV import, automatic redirection when an address changes, 404 log.
* List of the images without alternative text, to fill in from the media library.
* Dashboard: review of the whole site, with a link to fix each point.
* Google Search Console: figures of each page and opportunities to win clicks. Google Analytics through Site Kit.
* With EO Tools, the AI audits the site and proposes changes, which a person validates.
