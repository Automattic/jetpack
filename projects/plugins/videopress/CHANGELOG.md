# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

## 4.1 - 2026-12-18
### Added
- Add abilities that let AI agents read and update videos, set posters, and read and change the VideoPress settings. [#56243]

### Changed
- Admin menu: Draw a smaller Jetpack menu icon on WordPress 7.2 and later, so it sits better beside the new line icons, and center it vertically in the folded and mobile menus. [#55594]
- Connection: Let any connected administrator transfer connection ownership, not only the current owner. [#55900]
- My Jetpack: Compare free and paid Social features alongside Jetpack Pro when available. [#56157]
- Readme: the free plan has 5 videos and 1 GB. [#56093]
- Update dependencies. [#56045]
- Update package dependencies. [#55217]

### Fixed
- Connection: Improve the security of requests to WordPress.com. [#56328]
- My Jetpack: Keep the "Popular upgrade" label white when other styles change paragraph colors. [#56154]
- My Jetpack: Show an error with a Reload button when the Overview can't load the site's features. [#56182]
- My Jetpack: Show consistent discount percentages and billing periods when comparing upgrade offers. [#56254]
- Only show the "finish your video upload" notice when someone tries to save or publish during an upload, and stop "Save draft" from saving the post before the video is uploaded. [#56262]
- Private videos: Count a video as part of a page only when the page itself displays it. [#56328]
- Private videos: Harden Paid Content plan checks. [#56328]
- Save a video's rating on the site when its details had no rating before. [#56243]

## 4.0 - 2026-12-10
### Added
- Connection: Tell administrators when the connection owner is no longer an administrator, and let them take over the connection where the site allows it. [#55726]

### Changed
- Connection: Offer to transfer ownership when deleting the connection owner from the Users screen. [#55637]
- Dashboard: Switch between My Jetpack and the VideoPress dashboard without a page load. [#55406]
- General: Update minimum WordPress version to 7.1, tested up to 7.2. [#55960]
- My Jetpack: When deactivating features in bulk, name the plugins that were deactivated with them. [#55838]
- Update dependencies. [#55593]
- Update package dependencies. [#55595] [#55619] [#55621]
- Video block: Explain why a video preview failed to load and make "Choose another video" return to the upload screen. [#55604]

### Fixed
- Activity Log: Fix a loop that could flood the database with writes when the Activity Log is first switched on. [#54756]
- Activity Log: On the free plan, explain why search, filters and the date picker are locked. [#55956]
- Caption manager: Show a video's caption tracks only to people who can edit that video. [#55997]
- Channel: Show a video's transcript only to people who may watch the video. [#55997]
- Channel: Show no title, description or poster for private or 17+ videos, and none for videos from other sites. [#55997]
- Connection: Keep the site's https URLs when they are reported to WordPress.com during command-line cron or WP-CLI runs. [#55355]
- Connection: Say a firewall or security plugin may be blocking the connect request when it answers with its own page, instead of suggesting to deactivate plugins. [#55634]
- Dashboard: Open a video or playlist page only when its link holds a valid ID, and show the not-found page otherwise. [#55997]
- Media Library: Match each video only to the attachment that stores its exact VideoPress ID, and keep users from changing that ID through custom fields. [#55997]
- My Jetpack: Fix oversized text and buttons in notices. [#55509]
- My Jetpack: Give each purchase page a heading for screen readers. [#55754]
- My Jetpack: Give the connection screen a heading for screen readers. [#55778]
- My Jetpack: Keep the purchase buttons in line on the VideoPress upgrade page when prices cannot be loaded. [#55688]
- My Jetpack: Turn VideoPress off from its switch while the Jetpack plugin is also active. [#55680]
- Newsletter emails: Show a link to the post instead of a video's poster or thumbnail for a Video block whose video is private, rated 17+ or no longer served. [#55997]
- Overview: Fix a chart crash when its data changes while a tooltip is open. [#55971]
- Playlist: Only load VideoPress player addresses into the playlist player. [#55997]
- Playlists: Leave playlists from password-protected, subscriber-only and paywalled posts out of the site playlist list, while keeping them in the dashboard for their editors. [#55997]
- Pricing table: Line up the last feature row's name with its values. [#55688]
- Private videos: Apply a Paid Content block's plans to videos a Latest Videos Playlist inside it shows. [#55997]
- Private videos: Only let a post authorize the videos shown on its own page. [#55997]
- Safe Mode: Check again whether the site still needs Safe Mode when an admin reopens it from the admin bar, and don't treat a later Safe Mode as already confirmed after an earlier one ended. [#55556]
- Safe Mode: Don't end Safe Mode during a WP-CLI run that can't tell the site's address, on sites that build their address from the requested host name. [#55556]
- Subtitles: Send a private video's playback token only with requests for its own subtitle and chapter files, and offer Edit and Download once its track list has loaded. [#55997]
- Video block: Send poster, track and video detail requests only for a valid VideoPress ID. [#55997]
- Video block: Wait for a video's details to load before they can be edited, and save only the details changed in the block settings. [#55997]

## 3.9 - 2026-11-30
### Added
- Add a Playlists tab to the dashboard to create, edit, publish and delete your video playlists. [#54504]
- Add camera recording with selectable filters, animated controls, mirrored preview, and trim-and-cut editing before uploading from the dashboard and VideoPress block. [#54233]
- Channels: Add search for words spoken in videos, opening each result at the matching moment. [#54642]
- Connection: Note that moving a Jetpack plan is an additional step when transferring connection ownership, and link to the support doc on transferring a plan. [#54527]
- Connection: Show connection errors on the Connectors card, and keep showing the connection owner when their account connection breaks. [#53596]
- Dashboard: Show a notice on every tab while only logged-in users can play your videos. [#55392]
- Make the Trim & cut editor available in the video dashboard and block editor. [#54053]
- Site Health: Add Jetpack connection details to the Info tab and the copied site info report. [#54269]

### Changed
- Connection: Ask for confirmation before disconnecting your user account, and offer to transfer ownership first when you own the connection. [#53865]
- Connection: Show a clear message when connecting the site to WordPress.com from the Connectors card fails, instead of WordPress.com's raw error text. [#54035]
- Connection: Show the terms of service line under the pricing table at the WordPress design system's text size. [#53892]
- Connection: Use one wording across My Jetpack and the Connectors screen for the consent notice shown before connecting, for Offline Mode, and for the ownership lock. [#54034]
- Connection: When disconnecting the site from the Connectors card, list the plugins that will stop working and link to help. [#53861]
- Dashboard: Load the Library page with fewer requests. [#55210]
- Dashboard: Load the media library only when uploading a thumbnail, so the dashboard loads less on each visit. [#55121]
- Dashboard: Show portrait videos in a tall player on the video details page instead of a small letterboxed one. [#55298]
- Dashboard: Switch the Library and Playlists between grid and table in one click. [#54990]
- Library: Always show the Upload to VideoPress button on local videos. [#55394]
- My Jetpack: Call the header's connection panel and its button "Jetpack Connection", without repeating it in the button's name during a connection error. [#55434]
- My Jetpack: Connect a WordPress.com account from feature cards that need one. Show feature states through switches or buttons instead of redundant Active or Inactive badges, and show host restrictions below descriptions. Leave features out of Available when their only action is an install you cannot make. [#53990]
- My Jetpack: Highlight expiring and expired plans in the account panel under your avatar, list them first with a renew link, and show other plans as active until their renewal date. [#54781]
- My Jetpack: Leave the recommendation to install or activate plugins included in a bundle plan out of the Jetpack menu notification badge. [#54355]
- My Jetpack: On sites with Jetpack Pro, replace "Purchase a plan" with "Upgrade to Complete", which goes straight to checkout. [#54862]
- My Jetpack: On the Features tab, keep a plugin's switch busy until its card is up to date after a failed change, or after any change on sites that also run Jetpack. [#54156]
- My Jetpack: Open supported Modules links in Features when Jetpack is active. [#53992]
- My Jetpack: Open the Jetpack Connection details on the Connectors screen from the header's Manage connection link. [#54276]
- My Jetpack: Remember whether you last picked the grid or the list layout on the Features tab, and open the tab in that layout next time. [#54925]
- My Jetpack: Remove the Features link from the footer, since the header already links to it. [#55266]
- My Jetpack: Return to the license screen after you connect your account from "Activate a license", and show the WordPress.com connection screen made for your site's plugins. [#54697]
- My Jetpack: Return to the page you were on after you connect your account or restore the connection from the header, and show the WordPress.com connection screen made for your site's plugins. [#54748]
- My Jetpack: Show the avatar and connection status control in the header by default, with access to connection and plan details. [#54225]
- My Jetpack: Show the Features page on sites in Offline Mode, without connecting to WordPress.com. [#54216]
- My Jetpack: Show the WordPress.com connection screen made for your site's plugins when you connect your account from a product card. [#54615]
- My Jetpack: Show the WordPress.com connection screen made for your site's plugins when you connect your account from the Features tab. [#54867]
- My Jetpack: Turn a module on once Install Jetpack or Activate Jetpack on its card finishes setup. [#54007]
- Overview: Make the date range picker keyboard-navigable with arrow keys. [#54200]
- Safe Mode: Show the Jetpack Safe Mode admin bar item while the choice is still pending, style it on the front end of the site too, and have it open My Jetpack from Jetpack pages that can't show the Safe Mode screen. [#55024]
- Show the error when connecting from the pricing table fails in a notice above the table, so it no longer pushes the paid plan's button out of line. [#54218]
- Style the Latest Videos Playlist search, sort and length controls to match the playlist and the theme. [#54738]
- Update package dependencies. [#53869] [#54118] [#54391] [#54512] [#54557] [#54666] [#54703] [#54706]
- Update the recommended Jetpack bundles in the plugin description. [#53978]
- Use the design system progress bar for the upload, processing and storage meters. [#54512]

### Fixed
- Activity Log: Show an empty date picker on the free plan, instead of a date range it does not apply. [#53982]
- Charts: Wait for a chart's size before drawing it, so charts and their legends no longer jump into place as a page loads. [#54720]
- Connection: Explain why connecting the site failed instead of showing a raw or generic error. [#53289]
- Connection: Fix the connect button staying busy after the connection to WordPress.com fails to start. [#54613]
- Connection: Fix the Safe Mode window in My Jetpack opening empty, with no choices. [#54030]
- Connection: Keep a Safe Mode screen left open, for example in another tab, from disconnecting a site that is no longer in Safe Mode. [#55402]
- Connection: Keep the progress indicator on screen after clicking Restore Connection until the redirect to WordPress.com. [#54744]
- Connection: Let a second administrator fix a broken connection owner by connecting their own account, which makes them the new owner. [#54469]
- Connection: Show clearer messages when the connect request to your site fails, for example because its REST API is disabled or a PHP error broke the response. [#55435]
- Connection: Show connection owner names containing characters like & correctly. [#54197]
- Connection: Stop showing a connection error notice for a request signature mismatch, which reconnecting rarely fixes. [#54469]
- Dashboard: Center notifications at the bottom of the screen over the page content, not under the admin menu edge. [#55387]
- Dashboard: Show an error when a video details or privacy change is not saved, instead of reporting success. [#54929]
- Dashboard: Show one upgrade notice, with an option to activate an unused license, instead of two separate banners. [#55397]
- Dashboard: Tell an administrator whose own WordPress.com account is not connected that only their account is missing, instead of asking them to set up VideoPress. [#55393]
- Editor: Prevent timeline handles from jumping after releasing a drag outside the timeline. [#54049]
- Footer: Show the Features link to administrators only. [#54541]
- Format numbers in the site's full locale, so Traditional Chinese sites read 萬 instead of 万. [#55479]
- Keep the playhead in place when adjusting trim handles. [#54045]
- Keep the post from being saved or published while a video is still uploading in the VideoPress block, so the video is not lost. [#55492]
- Media Library: Fix bulk-deleting many videos timing out; deletion now shows progress and lists any item that could not be deleted. [#55197]
- My Jetpack: Announce the same connection status on the header's account button as in its panel, and read that status first when the panel opens from the keyboard. [#55431]
- My Jetpack: Bring the first Features results into view after changing the filter or search while scrolled down. [#54201]
- My Jetpack: Don't install a product's plugin when plugin installs are turned off or the user can't install plugins. [#55295]
- My Jetpack: Explain why a Jetpack Pro license can't be activated on a site. [#55383]
- My Jetpack: Fill checked checkboxes in the Features list with the selected filter's color, show their focus ring only for keyboard focus, and show one focus ring per control instead of two. [#54608]
- My Jetpack: Fix a fatal error when activating Jetpack VideoPress beside an older Jetpack plugin. [#54012]
- My Jetpack: Fix the Learn more, Manage and Connect buttons on recommendation cards, which did nothing. [#55177]
- My Jetpack: Fix the Overview showing a product's old status after a feature is switched on or off on the Features tab. [#54311]
- My Jetpack: Fix the Security and Growth filters on the Features tab showing no features. [#54496]
- My Jetpack: Keep the Help tab's cards inside their column on narrow screens. [#53847]
- My Jetpack: Return to the tab you came from with the back link on product upgrade screens. [#54101]
- My Jetpack: Show no paid plan price instead of $0 and NaN on upgrade pages with one price per plan, such as Stats, Backup, Social and VideoPress, when prices cannot be loaded. [#54024]
- My Jetpack: Show the correct product status and use the active plugin copy when turning products on or off with both stable and Beta or development copies installed. [#53994]
- My Jetpack: Show the manual-install notice and disable the install buttons on product pricing pages when the site cannot install plugins. [#54825]
- My Jetpack: Stop offering retired Security and Growth plans while preserving existing subscriptions. [#53854]
- My Jetpack: Stop showing $0.00 for paid plans on recommendation cards when prices cannot be loaded. [#54458]
- Play private videos placed in a site template on pages without a post, such as a 404 page. [#55496]
- Private videos: Apply the post's password check to video access. [#55287]
- Recording: Explain camera and microphone errors with steps to fix them, and retry once access is allowed. [#54509]
- Safe Mode: Show the WordPress.com address correctly instead of reversed after Safe Mode checks the connection again. [#55142]
- Safe Mode: Stop showing the Safe Mode screen to non-admins once an admin has chosen to stay in Safe Mode. [#55015]
- Stats: Fix incorrect video statistics on sites configured to use HTML query separators. [#54262]
- Stop the upgrade screen from briefly offering Jetpack Complete before Jetpack Pro. [#54839]
- Uploads: Report failures when an upload cannot be initialized. [#54475]
- Video block: Attach newly uploaded videos to the post or page being edited. [#54044]

## 3.8 - 2026-10-20
### Added
- Add a Channel Details block to channel sites, with the channel's handle, subscribers, videos, playlists, views and start date. [#53506]
- Add an Episode Navigation block. [#53509]
- Add a page per playlist on channel sites, with All Playlists cards linking to it and a Video Playlist block option to show the playlist being viewed. [#53504]
- Add a Playlist Details block. [#53508]
- Add a Video Details block, and let the VideoPress Video block play the newest upload. [#53507]
- Add trim and cut editing to the video block toolbar and clarify the editor tool icons. [#53100]
- Connection: Add a Connected view to the Users page listing users with a linked WordPress.com account. [#53150]
- Connection: Transfer connection ownership to another administrator without leaving your site. [#53359]
- Connection: Transfer connection ownership to another connected administrator from the Connectors page. [#53581]
- Let channel blocks show authors a call to action while a channel has no videos or playlists. [#53510]
- Let the Latest Videos Playlist block sort, search, filter by length and paginate, and show view counts. [#53505]
- Let the Video Playlist block show a playlist published on the site, and let the All Playlists block sort by last update and show each playlist's last update and length. [#53657]
- My Jetpack: Add an Available filter to the Features list. [#53308]
- My Jetpack: Add catalog-controlled Pro offers and preserve existing plan management. [#53421]
- My Jetpack: Recognize Jetpack Pro subscriptions and licenses. [#53424]

### Changed
- Connection: Link the connection owner's name on the Connectors card to their profile, and update the card without reloading the page when a non-owner disconnects their account. [#53785]
- My Jetpack: Line up notices with the cards below them, and drop the grey background behind the Features grid and list buttons. [#53759]
- My Jetpack: Refresh Pro availability while preserving existing offers. [#53425]
- My Jetpack: Show a connection error on the Overview connection card while your account is still to be connected, instead of only asking you to connect it. [#53409]
- Open this site's video pages from a Video Playlist in the same tab, and mark the video being viewed. [#53502]
- Settings: Match the card spacing and top margin of the other Jetpack settings screens. [#53607]
- Update package dependencies. [#53004]

### Fixed
- Connection: Translate the Connectors card's text on sites that don't use English. [#53179]
- Dashboard: Announce the views trend chart correctly to screen readers. [#53202]
- My Jetpack: Hide other plugins' notices while the setup screen is open, and stop the full-screen layout breaking when another plugin adds an admin body class first. [#52765]
- My Jetpack: Make the connection screen's Connect button and footer links reachable on shorter screens. [#53402]
- My Jetpack: Show the highest-priority notice first when several are set at once. [#53400]
- My Jetpack: Stop reporting an error when switching VideoPress off while the Jetpack plugin is inactive. [#53371]
- Only open a channel video page for a video uploaded to this site. [#53501]
- Prevent new uploads from reusing video attachment IDs after a site restore. [#53791]
- Show failed conversions with delete and re-upload guidance, and retry locked resumable uploads. [#53614]

## 3.7 - 2026-10-07
### Security
- Playback: Strengthen authorization for private videos. [#53240]

### Added
- Add an All Playlists block that lists every Video Playlist published on the site as a grid or a list. [#52724]
- Add an optional trim and cut editor with preview, undo, and original video restoration. Keep the editor available during processing, reduce background status checks, refresh delayed timeline thumbnails, and allow retrying failed edits. [#52857]
- Add a setting to turn off sharing for every video on the site. [#52991]
- Add title and description settings to the Video Playlist block, recorded in a site-wide playlist index. [#52729]
- Give every video its own page for themes that support it, and add a "Show the video being viewed" option to the video block. [#52666]
- Library: Edit video details while uploads are in progress. [#53030]
- Onboarding: Add an introductory video to the first-run welcome modal. [#53208]
- Video Playlist and Latest Videos Playlist blocks: Add a setting to hide the player. Clicking a video then opens it on VideoPress in a new tab, or reveals the player and plays it. [#52808]
- Video Playlist block: Show the playlist title as an editable heading above the playlist, with a setting to turn it off. [#52825]

### Changed
- Activity Log: Show the connection error notice only when a connection error has been recorded. [#52977]
- My Jetpack: Show a Features tab in place of the Products tab. [#52785]
- My Jetpack: Show product cards flat, without a drop shadow. [#52988]
- Overview: Show the views chart tooltip on the WordPress design system tooltip surface. [#52850]
- Pricing: Keep focus on information icons when their tooltips open, announce the content to screen readers, and show a focus ring after clicking them. [#52736]
- Show the ad-free, customizable player as included in the free plan on the VideoPress plan comparison. [#53181]
- Update package dependencies. [#52999]
- Use core snackbar notice placement. [#52193]

### Removed
- Remove the legacy dashboard. Sites that turned off the modern dashboard no longer get a Jetpack > VideoPress menu. [#53068]

### Fixed
- Admin: Keep the Learn more support link up to date through the redirect service. [#52907]
- Ask before deleting videos, and warn before leaving the page while an upload is running. [#52815]
- Caption manager: Warn when a private video's preview may not play. [#53066]
- Connection: Fix reconnecting your WordPress.com account so it no longer disconnects other users and clears the broken-connection notice on the first attempt. [#52851]
- Connection: Let users without admin access reconnect their own broken account from the connection error notice. [#52718]
- Connection: Stop Site Health from showing spurious connection failures — remove the redundant outbound HTTP/HTTPS checks, and no longer prompt a reconnect when the WordPress.com connection test is inconclusive. [#52916]
- Connection: Stop users who cannot set up the site connection from becoming the connection owner when the owner's connection is missing. [#52880]
- Dashboard: Fix a just-uploaded video briefly showing up a second time as a local video in the Library. [#52822]
- Dashboard: Keep the views trend chart's comparison lines distinguishable, including for color-blind viewers. [#52680]
- Keep the editing preview on retained footage when playback reaches a trim or trailing cut. [#53219]
- Library: Show a loading state until the video library is loaded. [#52819]
- My Jetpack: Fix the layout of the connection screen for right-to-left languages. [#52749]
- My Jetpack: stretch the tab content background to the full height of the page. [#52633]
- Scroll the timeline while dragging cuts beyond the visible area. [#53218]
- Show an error and stop the Get VideoPress button from staying busy when checkout cannot start. [#53069]
- Show Jetpack in-dashboard messages on the dashboard again. [#52641]
- Start new cuts at the playhead, or end there when it is at the end of the video, and keep a gap from existing cuts. [#53216]
- Upgrade: Send WordPress.com sites to the Business plan instead of an incompatible VideoPress product. [#52923]
- Video block: Offer an upgrade action when uploads require a paid plan. [#52983]

## 3.6 - 2026-09-23
### Added
- Add a Latest Videos Playlist block that plays the site's newest VideoPress videos, with the number of videos set in the block settings. [#52665]

### Changed
- My Jetpack: Answer module switch clicks immediately, and explain what happened when a change fails. [#52494]
- With the inline player setting on, draw the play button like the player's and show a loading spinner from the click until the player has loaded. [#52574]

### Fixed
- Chapters: Show specific validation messages for chapters entered in video descriptions. [#52488]
- Connection: Report a broken connection on My Jetpack's connection card instead of claiming everything looks good, and show a break only the connection owner can repair as a warning, not an error, to everyone else. [#52130]
- Fix private video playback on sites using WPML. [#52659]
- Footer: Hide Products and Help links when My Jetpack is unavailable. [#52557]
- My Jetpack: Point users who cannot connect the site at an administrator, instead of an onboarding screen they cannot complete. [#52614]
- My Jetpack: Show each notice once instead of twice. [#52494]
- Pricing: Open information tooltips with the keyboard and dismiss them with Escape. [#52661]
- Show each number on the views trends chart's value axis once when counts are small. [#52588]
- With the inline player setting on, show the poster of private videos, and of videos the server could not look up, before they are played instead of a black box. [#52574]

## 3.5 - 2026-09-18
### Added
- Add a "Learn more" support link to the admin page. [#52111]
- Add a setting to render players in the page from one shared player script instead of one frame per video. [#52244]
- Add a site-wide setting to turn off player preloading for every embed. [#51991]
- Connection: Surface SSL certificate verification failures reported by WordPress.com as a connection error notice. [#52035]
- Invite the first upload with a dropzone when the video library is empty. [#51717]
- My Jetpack: Allow the Automattic for Agencies banner to be dismissed. [#51441]
- With the inline player setting on, show each video's poster and load the player only when it is played. [#52011]
- With the shared player setting on, the block editor previews video blocks with the same shared player instead of one frame per block. [#52052]

### Changed
- Boost: Wait up to four minutes for slow speed tests in My Jetpack instead of timing out after two. [#51605]
- Charts: follow the WordPress admin color scheme for chart series colors. [#51535]
- Charts: update chart grid, axis and label colors immediately when the theme changes. [#51687]
- Connection: Show every connection error in one notice, each with the account it affects, and link to Site Health when a firewall is blocking WordPress.com. [#51504]
- Dashboard: Display video library thumbnails in a 16:9 aspect ratio. [#52318]
- Dashboard: Open the file picker directly from the welcome modal's Upload a video button, then land on the Library to follow the upload's progress. [#51791]
- Hide the VideoPress sidebar item when VideoPress is not active. [#52156]
- My Jetpack: Restyle dashboard notices to match the WordPress design system. [#52290]
- My Jetpack: Show the dashboard in the new rounded admin page frame. [#52446]
- My Jetpack: Show the Jetpack menu notification badge when a connection error is detected. [#52332]
- Sidebar: sort Jetpack menu items alphabetically, pinning My Jetpack to the top and external links and Settings to the bottom. [#52003]
- Update package dependencies. [#51701] [#51802] [#52187]
- VideoPress: refine the welcome modal type scale, match the upload dropzone text to the design system's empty state, and drop the duplicate header Upload button while the empty-library dropzone is showing. [#52061]

### Fixed
- Activity Log: Fix the page overlapping the admin menu in right-to-left languages. [#51963]
- Activity Log: honor the module setting, so the page can be turned off. [#52409]
- Admin dashboards: Keep the page header and content in view when the wp-admin menu is taller than the window. [#51696]
- Avoid free-plan limits and upgrade prompts when site features cannot be loaded. [#52050]
- Charts: Fix unreadable axis labels in forced-colors mode. [#52268]
- Charts: keep chart tooltips under sticky and fixed page elements. [#51640]
- Charts: Place line and area chart date ticks on the site's time zone boundaries, name the hour in tooltips on hourly data, and read hour labels in the site's own locale rather than a forced 12-hour clock. [#51813]
- Charts: Restore keyboard focus after dismissing line chart tooltips. [#52284]
- Charts: Stop the first and last dates on a chart's horizontal axis from being cut off. [#52112]
- Connection: Fix a stale connection error notice that could persist on healthy sites. [#52264]
- Connection: Hide connection error notices from users who cannot fix the connection. [#52049]
- Dashboard: Continue the wp-admin menu color behind the page frame on WordPress.com and third-party admin color schemes. [#51619]
- Dashboard: Keep the video editor footer at the bottom of the page. [#52489]
- Dashboard: Make the welcome=1 review parameter reopen the welcome modal after it has been dismissed. [#51791]
- Fix selecting thumbnail frames from private videos and prefer browser-compatible video renditions. [#52158]
- Fix the dashboard rendering blank on WordPress 7.0.x, where the welcome modal crashed on the missing public ThemeProvider export. [#51847]
- Fix the VideoPress block failing to load in the editor on WordPress.com-hosted sites. [#52362]
- JITM: Fix missing messages and a console error on sites without the Jetpack plugin active. [#51733]
- Keep admin icons colored after the @wordpress/icons 16 update, which draws them as strokes. [#52187]
- Keep keyboard focus on the first or last data point when an arrow key reaches the end of the views trends chart, return focus to the chart when Escape closes a tooltip, stop a focused chart from swallowing keys it does not use such as Page Down, and close the tooltip when the series it describes is hidden. [#50140]
- My Jetpack: Keep the Automattic for Agencies banner hidden after dismissing it and switching tabs. [#51441]
- My Jetpack: Show the right product status as soon as fresher plan data is available, instead of reusing an earlier lookup. [#52009]
- My Jetpack: Stop repeating the partner lookup request on every page load. [#51441]
- Playlist block: Wrap long unbroken video titles and decode HTML entities in titles on the front end. [#51849]
- Say when a video upload failed because of a Jetpack connection problem, instead of only "Upload failed". [#51541]
- Say when a video upload from the Video block failed because of a Jetpack connection problem, instead of only "Failed to upload your video". [#51541]
- Show the Jetpack connection error notice on the VideoPress dashboard again. [#51541]
- Status: Detect a site served on any 127.0.0.0/8 loopback address, or on 0.0.0.0, as a local site. [#51311]
- Stop the dashboard frame from flashing while loading and when switching admin pages. [#52235]

## 3.4.1 - 2026-08-26
### Added
- Add a first-run welcome modal to the dashboard. [#51520]

### Changed
- General: Update minimum WordPress version to 7.0. [#51370]
- My Jetpack: Show what Paid Stats actually adds — UTM tracking, device stats, and region & city locations — instead of commercial use. [#51410]
- Redesign the video details page: group details into one card in a wider layout, move the player and settings into a side column, and add thumbnail tiles, collapsible sections, and an Add to content action. [#51480]
- Tested up to WordPress 7.1. [#51370]

### Removed
- Updated PHP version requirements to PHP 7.4 or newer. [#51515]

### Fixed
- Charts: draw labels at the design system's font weight and size. [#51452]
- Connection: Update wording for some connection error notices. [#51360]
- Fix a timeout error when updating a video poster from the media library. [#51479]
- Fix private video playback authorization for videos embedded through synced patterns and Video Playlist blocks, let private videos preview in the block editor canvas, load live metadata for private playlist entries for authorized viewers, and show a lock placeholder on playlist thumbnails of private videos the viewer cannot access. [#51569]
- My Jetpack: always label the license activation link 'Activate a license'. It previously read 'Activate a new license' on sites with a plan, even when no licenses had been activated. [#51283]
- My Jetpack: Stop the Stats dashboard from asking which plan you want again after Start for Free was already chosen. [#51413]

## 3.4 - 2026-08-19
### Changed
- Update package dependencies. [#51399]

### Fixed
- Connection: Stop showing a duplicate account notice when your WordPress.com email differs from your site email only in letter case. [#51285]

## 3.3 - 2026-08-13
### Added
- Add the Activity Log page to wp-admin, so it is available without the Jetpack plugin installed. [#51224]

### Changed
- Update dependencies. [#50473]
- Update package dependencies. [#50510] [#50529] [#50751]

## 3.2 - 2026-07-09
### Added
- Add a site-level setting to turn off auto-generated subtitles. [#50014]
- Add presentation to the player iframe allow list to enable casting from embeds. [#50215]
- Resumable video uploads are now verified as they arrive, instead of re-reading the whole file once the upload completes. [#50054]

### Changed
- Dashboard: Release modernized VideoPress dashboard. [#49023]
- Remove unneeded development and documentation files from the published plugin. [#49014]
- Update composer.lock files. [#48743] [#49415]
- Update minimum WordPress version to 6.9. [#49021]
- Update package dependencies. [#48405] [#48735] [#49218] [#49273] [#49492] [#49631] [#49691] [#49757] [#49793] [#49831] [#50097] [#50183]

### Fixed
- Fix admin page crash on video upload/delete when the free-plan upgrade nudge is shown. [#49340]
- Fix fatal error on My Jetpack when the current stable Jetpack plugin is active. [#49994]
- Fix the media library "Edit video details" link so it opens the modernized dashboard. Old links now redirect to the new location. [#50323]
- Fix the post-connection redirect so the modernized dashboard returns users to the VideoPress page instead of a 404. [#49168]
- Load VideoPress Overview stats even when the Jetpack Stats module is inactive. [#50326]

## 3.1 - 2026-05-14
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]
- Update package dependencies. [#48106]

### Fixed
- Prevent the "Add new video" button from disappearing on the admin dashboard after the first video is uploaded. [#48690]
- VideoPress admin: Add padding around the Settings section, make the hero full width on medium screens, and remove an empty pagination placeholder below the video library. [#48131]

## 3.0 - 2026-04-16
### Changed
- Tested up to WordPress 7.0. [#48114]
- Update package dependencies. [#48064]

## 2.9 - 2026-04-10
### Changed
- Dependencies: Update lock file to keep root requirements in sync. [#47418]
- Remove header border-bottom from the admin page for a cleaner unified header appearance. [#47313]
- Switch to Native TypeScript compiler based on Go. [#47375]
- Update dependencies. [#47472]
- Update design of the sidebar upsell. [#47909]
- Update package dependencies. [#47002] [#47021] [#47099] [#47173] [#47285] [#47300] [#47371] [#47496] [#47505] [#47684] [#47825] [#47890] [#47998]

### Fixed
- Admin Page: Restore border on header component. [#47425]

## 2.8 - 2026-02-04
### Added
- Adding Jetpack Protect details page for users without the dedicated Jetpack Protect plugin. [#46630]
- IDC: Add revalidation for IDCs. [#46268]

### Changed
- My Jetpack: Check red bubble notification async when cache is not available. [#46396]

### Removed
- General: Update minimum WordPress version to 6.8. [#46801]

### Fixed
- Clarify error messages when video uploads fail due to plan limitations. [#46668]
- Fix compatibility with Gutenberg 22.4 by removing invalid null timezone argument from dateI18n calls. [#46928]
- Fix upgrade notice incorrectly showing for A4A (Automattic for Agencies) VideoPress customers by using dynamic features API instead of hardcoded plan slugs. [#46835]
- Fix video query to only return VideoPress videos instead of all video types. [#46689]

## 2.7 - 2025-11-21
### Added
- Tested up to WordPress 6.9. [#45571]

### Changed
- Update dependencies. [#45488]
- Update package dependencies. [#45478] [#45652] [#45676] [#45756] [#45915]

### Fixed
- Jetpack: Remove getIconColor functions for block icons. [#45992]
- My Jetpack: Fix expiring renewal prompt to show all products. [#45995]
- My Jetpack: Fix visual compatibility issue with Hello Dolly plugin. [#45474]

## 2.6 - 2025-10-10
### Added
- Add typecheck support for E2E tests. [#44788]

### Changed
- Remove CRM installation nudge for Complete plan users. [#45026]
- My Jetpack: Fix multisite availability check for restricted products and modules. [#44710]
- Update package dependencies. [#44677] [#44701] [#44725] [#45027] [#45096] [#45097] [#45173] [#45200] [#45229] [#45298] [#45299] [#45334]

## 2.5 - 2025-08-05
### Added
- My Jetpack: Added analytics for empty product search results. [#44344]

### Changed
- Improve performance of WordPress.com comment likes by caching and minimizing API requests. [#44205]
- My Jetpack: Enable access to My Jetpack on WP Multisite. [#44260]
- My Jetpack: Unify the user connection flow with a unified screen. [#44469]
- My Jetpack: Update Stats card to include a chart for better analytics. [#43870]
- Sync: Ignore the ActivityPub Outbox CPT [#44222]
- Update package dependencies. [#44020] [#44148] [#44151] [#44206] [#44356]

### Fixed
- JITM: Fix ineffective caching due to expired plugin sync transient. [#44117]
- My Jetpack: Fix footer alignment for disconnected accounts. [#44468]
- My Jetpack: Prevent expiration alerts for products covered by active bundles. [#44586]
- My Jetpack: Restore plan purchase link. [#44535]
- Update JITMs to remove jQuery dependency. [#43783]
- Fix video row action button clickability by properly hiding stats on hover. [#44167]

## 2.4 - 2025-06-10
### Added
- Add more error logging. [#42959]
- Add My Jetpack tour. [#42880]

### Changed
- E2E Tests: Update config file encryption algorithm. [#43523]
- My Jetpack: Hide backup failure notice when backups are deactivated. [#43568]
- My Jetpack: Optimize the images for onboarding slider for faster page load. [#43473]
- My Jetpack: Update the onboarding UI, changing it to a single button [#43203]
- Update package dependencies. [#43071] [#43085] [#43326] [#43398] [#43400] [#43425] [#43578] [#43734] [#43839]

### Removed
- General: Update minimum WordPress version to 6.7. [#43192]

### Fixed
- Block editor: Fix layout issues with the Media Library modal buttons. [#43035]
- My Jetpack: Fix Onboarding UI responsiveness at 600px. [#43533]
- My Jetpack: Fix readability of license activation button on hover. [#43550]
- My Jetpack: Prevent social login from getting stuck when email input is not empty. [#43158]
- Update E2E tests. [#42956]

## 2.3 - 2025-04-07
### Added
- Add Account Protection initialization. [#40925]
- Add title to the attachment details view. [#42023]
- Connection: Disconnect all other users before disconnecting connection owner account. [#41923]
- Replace video embed with VideoPress block in Media & Text block. [#42522]
- Improve the onboarding experience of Jetpack guiding the users through a new onboarding process. [#42757]
- My Jetpack: Introduce a new onboarding screen to provide clear, step-by-step instructions for new users connecting to Jetpack. [#42523]

### Changed
- Code: Use function-style `exit()` and `die()` with a default status code of 0. [#41167]
- Connection: Allow pre-selected login providers. [#42662]
- Connection: Display connection status on Users page independent of the SSO module. [#41794]
- External Media: Move GooglePhotosMedia, OpenverseMedia, and PexelsMedia to `@automattic/jetpack-shared-extension-utils`. [#41078]
- General: Indicate compatibility with WordPress 6.8. [#42701]
- Update composer.lock [#40863]
- Update package dependencies. [#40980] [#41099] [#41286] [#41491] [#42163] [#42180] [#42384] [#42511] [#42809] [#42815]
- Update the unowned section from a product grid to a product list. [#41312]

### Fixed
- Components: Prevent deprecation notices by adding `__next40pxDefaultSize` to controls. [#42576]
- Ensure all files are uploaded when drag-and-dropped into editor. [#42312]
- Fix issue with VideoPress block with 0 height and width. [#41319]
- Ensure undo function works. [#42332]

## 2.2 - 2025-01-10
### Added
- Add tracks for connection banner. [#39732]
- My Jetpack: Update the recommendations section in My Jetpack to include a slider interaction for the cards. [#39850]

### Changed
- General: Indicate compatibility with the upcoming version of WordPress - 6.7. [#39786]
- Include `wp-polyfill` as a script dependency only when needed. [#39629]
- Resolve an issue where revoked licenses were incorrectly treated as unattached. This caused users to be redirected to the license activation page after site connection, even when unattached licenses were not valid for activation. [#40215]
- Social: Change My Jetpack CTA for Social from "Learn more" to "Activate". [#40359]
- Updated dependencies. [#40286]
- Updated package dependencies. [#39288] [#39302] [#39594] [#39653] [#39707] [#39999] [#40060] [#40116] [#40288] [#40363] [#40515] [#40564] [#40693] [#40815]

### Removed
- Connection: Remove deprecated `features_available` method. [#39442]
- Connection: Remove deprecated `features_enabled` method. [#39475]
- General: Update minimum PHP version to 7.2. [#40147]
- General: Update minimum WordPress version to 6.6. [#40146]

### Fixed
- E2E Tests: Only install single browser used by Playwright. [#40827]
- My Jetpack: Update GlobalNotice component to look better on mobile. [#39537]

## 2.1 - 2024-09-06
### Changed
- Internal updates.

## 2.0 - 2024-09-05
### Changed
- General: Dependency updates. [#38822] [#38942] [#39004] [#39111] [#39176]

## 1.9 - 2024-08-15
### Changed
- General: indicate compatibility with the upcoming version of WordPress - 6.6.
- Updated package dependencies.

### Removed
- General: update WordPress version requirements to WordPress 6.5.

## 1.8 - 2024-05-22
### Added
- Trigger a red bubble notification when a bad plugin install is detected.

### Changed
- Updated WordPRess tested version to 6.5.
- Updated minimum WordPress version requirement to WordPress 6.4.
- Switched to wp_admin_notice function to display notices.
- Updated to show installation errors only on the plugins page.

## 1.7 - 2023-11-21
### Changed
- Updated WordPress tested version to 6.4.
- Updated minimum WordPress version requirement to WordPress 6.3.
- Updated minimum PHP version requirement to PHP 7.0.

## 1.6-beta - 2023-10-17
### Added
- Added Divi Builder Compatibility.
- Added play button when the video block Show controls and Preview On Hover are enabled.
- Pick video block attributes from URL when pasting/inserting.
- Integrated video poster with Preview On Hover effect.

### Changed
- Indicate full compatibility with WordPress 6.3
- Updated WordPress version requirement to WordPress 6.2
- Made the Jetpack menu item default to point to My Jetpack.
- Hide core Video and embed VideoPress variations, when video block is available.
- Improved the connection prompt when the Jetpack VideoPress module is not active.
- Changed max duration of the Preview On Hover effect to ten seconds.
- Support autoplay playback option when Preview On Hover is enabled.
- Render VideoPress video block 100% dynamically instead of saving html representation.
- Video block: Create VideoPress video block when pasting URLs.
- Video block: Stopped saving HTML markup representation.
- Video block: Added Privacy and Rating panel to native block's settings.
- Video block: Added replace functionality for the native version of the block.
- Video block: Handle uploading video files when dropping in the editor canvas.

### Security
- Escape VideoPress attributes poster, and anchor when rendering block.

### Fixed
- Added a Notice when trying to edit a video that doesn't belong to the site.
- Added error handling for track files upload process.
- Handle block registration in the REST API request context.
- Defer assets enqueuing for non block themes so they don't load on every page.
- Enqueue token bridge file in the front-end only when required.
- Ensure the appropriate scripts are enqueued to support private VideoPress videos rendered by the VideoPress Divi module.
- Set video player position according to "starting point" and "duration".
- Avoid conflicts with Better Click To Tweet plugin.
- Fixed compatibility with Timber theme.
- Fixed false values not working on shortcodes.
- Fixed issue with disabled Privacy and rating panel.
- Fixed JITM layout on video edit page.
- Fixed playing state of poster mini-player.
- Fixed playback of private videos on private sites.
- Video block: Fixed blocking state when stopping an upload.

## 1.5 - 2023-03-22
### Added
- Added request and update video poster functionality
- Added label and help properties support for the TimestampControl component
- Added basic upload functionality to mobile app block version
- Added details panel to mobile app block's settings
- Added check to remove tracks from previous video after replacement on block

### Changed
- Indicated full compatibility with the latest version of WordPress, 6.2.
- Updated deprecated core prop
- Replaced loading placeholder
- Updated package dependencies

### Fixed
- Fixed video details form change detection
- Fixed race condition when saving the post too fast after uploading a video
- Fixed video library displaying arbitrary video in first page
- Fixed opening upload options automatically when  block is inserted from the block inserter menu (mobile)
- Fixed handling failed uploads on VideoPress block

## 1.4.0 - 2023-02-15
### Added
- Added connect banner to video block when required
- Added Share and Download sections to the video details page
- Added site default privacy in video block privacy control
- Added manual conversion panel to video block sidebar
- Added Preload Metadata control to the video block Playback panel

### Changed
- Updated package dependencies
- Updated video block transform to/from embed block
- Updated layout of video block when uploading a new file
- Updated videos gallery rendering with page and search parameters
- Updated chapters parser limitations
- Updated data request of private videos
- Updated the request handling when a user is not connected

### Removed
- Removed prompt to convert embed block to video block

### Fixed
- Fixed adding videos from the WordPress.com media library
- Fixed minor visual issues of the video block
- Fixed uploading video tracks for private videos
- Fixed error when local videos cannot be read
- Fixed block visualization for private videos
- Fixed custom CSS classes removed issue

## 1.3.0 - 2023-01-18
### Added
- Added Replace Control to the block
- Added anchor support to the block
- Added rating selector on video details edit page
- Added "publish first video" popover
- Added embed block transform from/to video block
- Added "Show video sharing menu" control to VideoPress block
- Added VideoPress shortcode
- Added privacy to the edit details page

### Changed
- Updated no video dashboard UI
- Updated footer of the uploader component
- Enhanced behavior when deleting multiple videos
- Filtered the video fields that re-render the player when changed

### Removed
- Removed src/client files from the final bundle
- Removed video chapters block

### Fixed
- Fixed layout visual issues
- Fixed issues when setting the video block video from the media library
- Fixed video attributes not being cleaned when replacing a video file
- Fixed duplicate uploads when replacing a video
- Fixed local videos listed as VideoPress videos
- Fixed player not rendering once file uploads
- Fixed title and description rendering on the block
- Fixed exception when deleting the last video of the page

## 1.2.1 - 2023-01-18
### Changed
- Updated package dependencies.

## 1.2.0 - 2022-12-05
### Added
- Added a static image for when the block acts as an example in Editor inserter.
- Added example image to the dynamic colors panel.
- Implemented tracks control implementation.

### Changed
- Updated tracks icon.
- We now include videos with Site Default privacy setting on the search results.

### Removed
- Removeed caption field from edit page.

### Fixed
- Fixed handling of chapters edition which previously overwrote existing video track file.
- Fixed issue where video meta could not be saved on a WP.com simple site.
- Fixed the thumbnail selection to allow selecting the last frame of the video.
- Fixed video block conversion from core/video.

## 1.2.0-beta - 2022-12-02
### Added
- Added a static image for when the block acts as an example in Editor inserter.
- Added example image to the dynamic colors panel.
- Implemented tracks control implementation.

### Changed
- Updated tracks icon.
- We now include videos with Site Default privacy setting on the search results.

### Removed
- Removeed caption field from edit page.

### Fixed
- Fixed handling of chapters edition which previously overwrote existing video track file.
- Fixed issue where video meta could not be saved on a WP.com simple site.
- Fixed the thumbnail selection to allow selecting the last frame of the video.
- Fixed video block conversion from core/video.

## 1.1.0 - 2022-11-22
### Added
- Added Download, Details, Privacy, Rating and Dimensions panel to block.
- Added file drop support also after first video on admin page.
- Added rating control to the block's admin page details panel.
- Added thumbnail selection from video frame on quick action and in edit details view for the admin page.
- Added VideoPress feedback link to the VideoPress block.

### Changed
- Allowed keyboard navigation on video quick actions.
- Renamed "Match video title" setting for "Dynamic color" in block settings panel.
- Updated Color Panel on block.

### Fixed
- Added Site Settings section for controlling site-wide privacy for videos.
- Fixed an issue with private VideoPress videos timing out when script loading is delayed.
- Fixed issue when setting video privacy.
- Fixed recognition of Jetpack Complete plan.
- Introduced a static list of video extensions allowed on VideoPress.
- Mitigated video re-rendering flicker.

## 1.0.0 - 2022-10-25
### Added
- Initial release.
