# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.71.0] - 2026-12-28
### Added
- Add an ability that lets AI agents delete a video, and let them find the posts that embed it first. [#56442]
- Chapters: Offer suggested chapters in the video dashboard's chapters editor too. [#56522]

### Changed
- Caption Manager: Use the shared notice component for the playback and validation messages. [#56557]

### Removed
- Remove the unused myJetpackConnectUrl from the block editor state. [#56372]

### Fixed
- VideoPress: Upload subtitle files dropped anywhere on the caption manager, instead of opening them in the browser. [#56506]

## [0.70.0] - 2026-12-21
### Added
- Add a feature flag for AI chapter suggestions in the chapters editor, off by default. [#56345]
- Chapters: Preview suggested chapters on the timeline before you accept them. [#56384]

### Changed
- Update package dependencies. [#56457]

### Fixed
- Onboarding modal: Remember the dismissal for each user, so it stays closed in every browser. [#56369]
- VideoPress: Show SRT subtitle files in the subtitle upload file picker on macOS. [#56450]

## [0.69.0] - 2026-12-18
### Added
- Add abilities that let AI agents read and update videos, set posters, and read and change the VideoPress settings. [#56243]

### Fixed
- Pricing: Show the same discount percentage as the upgrade screen in My Jetpack. [#56254]
- Save a video's rating on the site when its details had no rating before. [#56243]
- Tests: Ensure compatibility with WP 7.3+. [#56352]
- Video block: Only show the "finish your video upload" notice when someone tries to save or publish during an upload, and stop "Save draft" from saving the post before the video is uploaded. [#56262]
- VideoPress: Refuse uploads on WoA plans without VideoPress with the plan copy, not the free-plan limit. [#56298]

## [0.68.1] - 2026-12-17
### Fixed
- Private videos: Count a video as part of a page only when the page itself displays it.
- Private videos: Harden Paid Content plan checks.

## [0.68.0] - 2026-12-16
### Added
- VideoPress library: add Cancel for uploads that are queued or still sending. A cancelled upload stops and leaves the library. [#56250]

### Changed
- Explain on the video details page why a private video may have appeared after a plan change, and how to restore access. [#56146]
- Free plan: up to 5 videos; deleting one opens a slot. Update the dashboard limit, the upgrade copy and the editor upload error. [#56093]
- Update dependencies. [#56045]
- Update package dependencies. [#55217]

## [0.67.0] - 2026-12-10
### Changed
- Admin UI: Remove design token fallback for WordPress <7.1. [#55960]

## [0.66.1] - 2026-12-09
### Fixed
- Caption manager: Allow managing a video's caption tracks only on the site that video belongs to.
- Caption manager: Show a video's caption tracks only to people who can edit that video.
- Channel: Show a video's transcript only to people who may watch the video.
- Channel: Show no title, description or poster for private or 17+ videos, and none for videos from other sites.
- Dashboard: Open a video or playlist page only when its link holds a valid ID, and show the not-found page otherwise.
- Media Library: Match each video only to the attachment that stores its exact VideoPress ID, and keep users from changing that ID through custom fields.
- Newsletter emails: Show a link to the post instead of a video's poster or thumbnail for a Video block whose video is private, rated 17+ or no longer served.
- Playlist: Only load VideoPress player addresses into the playlist player.
- Playlists: Leave playlists from password-protected, subscriber-only and paywalled posts out of the site playlist list, while keeping them in the dashboard for their editors.
- Private videos: Apply a Paid Content block's plans to videos a Latest Videos Playlist inside it shows.
- Private videos: Only let a post authorize the videos shown on its own page.
- Subtitles: Send a private video's playback token only with requests for its own subtitle and chapter files, and offer Edit and Download once its track list has loaded.
- Video block: Send poster, track and video detail requests only for a valid VideoPress ID.
- Video block: Wait for a video's details to load before they can be edited, and save only the details changed in the block settings.

## [0.66.0] - 2026-12-07
### Added
- Add a site setting that turns off downloads for every video and stops them from being turned on for individual videos. [#55716]

### Changed
- Update package dependencies. [#55595] [#55619] [#55621] [#55738]
- Video block: Explain why a video preview failed to load, show the error in the standard error style, and make "Choose another video" return to the upload screen. [#55604]

### Fixed
- Newsletter: Show a sharp video thumbnail in emails. [#55728]
- Stats: Fix an error when another plugin replaces the response from WordPress.com. [#55617]
- VideoPress: Keep saving a video on its edit screen instead of redirecting to the VideoPress dashboard, which showed a blank or plan page. [#55775]

## [0.65.0] - 2026-11-30
### Changed
- VideoPress block and shortcode: play videos in the page on iPhones by default, instead of opening the system fullscreen player. Turning "Play Inline" off still gets the fullscreen player. [#55068]

## [0.64.0] - 2026-11-30
### Added
- Dashboard: Show a notice on every tab while only logged-in users can play your videos. [#55392]

### Changed
- Admin shell: Decide whether the dashboard joins the shell with the same check that registers its page. [#55310]
- Admin shell: Open VideoPress on WordPress.com Simple sites from the Jetpack menu without a page load. [#55523]
- Admin shell: Pass the dashboard page data through the shell member `data` key. [#55309]
- Library: Always show the Upload to VideoPress button on local videos, in both grid and table layouts. [#55394]

### Fixed
- Dashboard: Offer an unused license in the free-plan notice instead of a second, separate license banner. [#55397]
- Dashboard: Tell an administrator whose own WordPress.com account is not connected that only their account is missing, instead of asking them to set up VideoPress. [#55393]
- Play private videos in block templates on views without a post, such as a 404 page. [#55496]
- Video block: Keep the post from being saved or published while a video is still uploading, so the video is not lost. [#55492]

## [0.63.1] - 2026-11-23
### Changed
- Admin shell: Record the page view again when the shell shows the VideoPress page again. [#55078]
- Dashboard: Load the media library when a thumbnail upload opens it, instead of on every page load. [#55121]
- Dashboard: Show portrait videos in a tall player on the video details page instead of a small letterboxed one. [#55298]
- Dashboard: Skip the library count requests the Library page can answer without them. [#55210]
- Dashboard: Tell free-plan users on the Overview tab that they have used their one video, not that one upload is allowed. [#55247]
- Update dependencies. [#55058]

### Fixed
- Admin shell: Don't ask a second time about unsaved edits when the shell already asked before loading the page. [#55111]
- Channel: Only match and quote private videos' transcripts in playlist searches for site members. [#55157]
- Dashboard: Match the "Record a video" button height to the upload buttons beside it. [#55081]
- Media Library: Delete selected VideoPress videos a few at a time, with progress and per-item errors, and stop reporting a video as deleted when WordPress.com did not confirm it. [#55197]
- Private videos: Apply the post's password check to video access. [#55287]
- Video block: Validate preview-on-hover timing values so incomplete block attributes no longer emit PHP warnings or invalid player data. [#55198]

## [0.63.0] - 2026-11-16
### Added
- Channels: Find videos by words spoken in them, show the matching passage with its time, and open the video at that moment. [#54642]
- Join the admin shell, so switching to and from other Jetpack dashboards skips the page load when the admin shell flag is on. [#54768]
- Keep a searchable transcript of each channel video from its edited or VideoPress caption track, rebuilt when tracks change, and add a transcript REST route. [#54641]
- Register the video single-report page on the Premium Analytics dashboard. [#54185]

### Changed
- Admin shell: Declare the page title and subtitle shown while the dashboard opens, when the admin shell flag is on. [#54945]
- Dashboard: Switch the Library and Playlists between grid and table in one click. [#54990]
- Latest Videos Playlist: Style the search, sort and length controls and pagination like the playlist, with the theme's font and button styles. [#54738]
- Update package dependencies. [#54703]

### Fixed
- Dashboard: Ask before the Jetpack admin shell opens VideoPress at another screen while a video, trim, chapter or playlist edit is unsaved, and keep the trim and chapter editors from asking while another dashboard is on screen. [#54951]
- Dashboard: Show an error when a video details or privacy change is not saved, instead of reporting success. [#54929]
- Playlists: Load the Playlists tab on WordPress.com sites, where it showed "We couldn't load your playlists." [#54894]

## [0.62.0] - 2026-11-09
### Added
- Dashboard: Add a Playlists tab to create, edit, publish and delete video playlists, with every Video Playlist block setting. [#54504]

### Changed
- Stats dashboard: open the Top videos list tall enough for its ten entries. [#54603]
- Top videos widget: Take the chart's accessible name from the widget title instead of repeating it. [#54513]
- Update package dependencies. [#54512]
- Use the design system progress bar for the upload, processing and storage meters. [#54512]
- Use the design system tooltip for the upload buttons. [#54512]

### Fixed
- Recording: Explain camera and microphone errors with steps to fix them, and retry once access is allowed. [#54509]
- Uploads: Report failures when an upload cannot be initialized. [#54475]

## [0.61.0] - 2026-11-02
### Added
- Add camera recording with selectable filters, animated controls, mirrored preview, and trim-and-cut editing before uploading from the dashboard and VideoPress block. [#54233]
- Analytics: Play the video on its stats report. [#54291]

### Changed
- Overview: Make the date range picker keyboard-navigable with arrow keys. [#54200]
- Show the error when connecting from the pricing table fails in a notice above the table, so it no longer pushes the paid plan's button out of line. [#54218]
- Update package dependencies. [#53869]

### Fixed
- Stats: Fix incorrect video statistics on sites configured to use HTML query separators. [#54262]
- Video Playlist and Latest Videos Playlist blocks: Show the first video and a grid of thumbnails linking to the post in newsletter emails. [#54261]

## [0.60.1] - 2026-10-28
### Changed
- Update package dependencies. [#54118]

## [0.60.0] - 2026-10-26
### Added
- Make the Trim & cut editor available by default. [#54053]
- Top videos widget: Upload the first video from the widget's empty state and follow it while it processes. [#53887]

### Changed
- Require widget contract 2.0.0 of the Premium Analytics dashboard. [#53885]
- Top videos widget: Show the View all link and the CSV download in the card footer. [#53881]
- Update package dependencies. [#53951]

### Fixed
- Dashboard: Show why connecting the site failed on the pricing and connect screens. [#53289]
- Editor: Prevent timeline handles from jumping after releasing a drag outside the timeline. [#54049]
- Keep the playhead in place when adjusting trim handles. [#54045]
- Top videos widget: the title, description and help note declared in widget.json reach the translation catalog. [#53850]
- Video block: Attach newly uploaded videos to the post or page being edited. [#54044]

## [0.59.0] - 2026-10-20
### Added
- Channel blocks: Show authors a call to action, and optionally visitors a note, while a channel has no videos or playlists. [#53510]

### Changed
- Settings: Match the card spacing and top margin of the other Jetpack settings screens. [#53607]

## [0.58.0] - 2026-10-19
### Added
- Add a Channel Details block to channel sites, with the channel's handle, subscribers, videos, playlists, views and start date. [#53506]
- Add an Episode Navigation block. [#53509]
- Add a Playlist Details block. [#53508]
- Add a Video Details block, and let the VideoPress Video block play the newest upload. [#53507]
- Channel: Add a page per playlist. The Video Playlist block can show the playlist being viewed, its entries keep the playlist context, and All Playlists cards link to playlist pages and can hide the playlist being viewed. [#53504]
- Channel: Add the data layer the channel blocks read: video lists, play and subscriber counts. [#53503]
- Latest Videos Playlist: Add sorting, search and length filters, numbered pages, an option to leave out the video being viewed, and view counts with upload dates. [#53505]
- Show an upload link in Top videos when the site has no VideoPress videos. [#53469]
- Video Playlist block: Add a source setting to show a playlist published on the site, picked from a list and previewed in the editor. All Playlists block: Add a "Recently updated" order and an option to show each playlist's last update and length. [#53657]

### Changed
- Name the videos and their views above the Top videos list. [#53697]
- Update package dependencies. [#53004] [#53806]
- Use apply_shortcodes() terminology instead of do_shortcode(). [#53552]
- Video Playlist: Open this site's video pages in the same tab, and mark the entry of the video being viewed. [#53502]

### Fixed
- Channel: Only open a channel video page for a video uploaded to this site. [#53501]
- Name the Top videos chart after its widget, so screen readers can tell it apart from the other dashboard charts. [#53333]
- Prevent new uploads from reusing attachment IDs retained by VideoPress after a site restore. [#53791]
- VideoPress: Show failed conversions with delete and re-upload guidance, and retry locked resumable uploads. [#53614]

## [0.57.0] - 2026-10-12
### Added
- Add trim and cut editing to the video block toolbar and clarify the editor tool icons. [#53100]

## [0.56.0] - 2026-10-07
### Security
- Playback: Strengthen authorization for private videos. [#53240]

### Added
- Onboarding: Add an introductory video to the first-run welcome modal. [#53208]
- Show video posters in the Premium Analytics Top videos widget, linked to the video detail page. [#53011]

### Removed
- Remove the legacy VideoPress dashboard. The Jetpack > VideoPress menu now shows only when the modernized dashboard is available. [#53068]

### Fixed
- Dashboard: Show an error and stop the Get VideoPress button from staying busy when checkout cannot start. [#53069]
- Keep the editing preview on retained footage when playback reaches a trim or trailing cut. [#53219]
- Scroll the timeline while dragging cuts beyond the visible area. [#53218]
- Start new cuts at the playhead, or end there when it is at the end of the video, and keep a gap from existing cuts. [#53216]

## [0.55.0] - 2026-10-05
### Added
- Add a site setting that turns off sharing for every video and stops it from being turned on for individual videos. [#52991]
- Caption manager: Add a warning when a private video's preview may not play. [#53066]
- Channel: Give every VideoPress video its own page at `/videopress?v=GUID` for themes that opt in, and add a "Show the video being viewed" option to the video block. [#52666]
- Library: Add support for editing video details while uploads are in progress. [#53030]
- Register the Top videos widget of the Premium Analytics dashboard from this package. [#52909]
- Video Playlist block: Show the playlist title as an editable heading above the playlist, with a setting to turn it off. [#52825]

### Changed
- Overview: Show the views chart tooltip on the shared chart tooltip surface. [#52850]
- Update package dependencies. [#52999]

### Fixed
- Latest Videos Playlist block: List the site's videos on WordPress.com Simple pages. [#53001]
- Upgrade: Send WordPress.com sites to the Business plan instead of an incompatible VideoPress product. [#52923]
- Video block: Offer an upgrade action when uploads require a paid plan. [#52983]

## [0.54.0] - 2026-09-29
### Added
- Playlist blocks: Add a "Show player" setting; when off, clicking a video opens it on VideoPress. [#52808]

### Changed
- Use core SnackbarNotices instead of Jetpack GlobalNotices. [#52193]

### Fixed
- Admin: Keep the "Learn more" support link up to date through the redirect service. [#52907]
- Dashboard: Ask before deleting videos, and warn before leaving the page while an upload is running. [#52815]
- Dashboard: Stop logging a console error about missing Jetpack configuration. [#52809]

## [0.53.0] - 2026-09-28
### Added
- Add an All Playlists block that lists every Video Playlist published on the site as a grid or a list. [#52724]
- Add a site-wide playlist index option that records every published Video Playlist, and give the Video Playlist block title and description settings. [#52729]
- Add a trim and cut editor with preview, undo and original video restoration, behind the `jetpack_videopress_trim_cut` filter. [#52857]

### Fixed
- Dashboard: Fix a just-uploaded video briefly showing up a second time as a local video in the Library. [#52822]
- Library: Prevent the empty library prompt from appearing while videos are loading. [#52819]
- Show Jetpack in-dashboard messages on the dashboard again. [#52641]
- Show poster generation errors and allow retrying a failed video frame. [#52759]

## [0.52.0] - 2026-09-23
### Added
- Add a Latest Videos Playlist block that plays the site's newest VideoPress videos, with the number of videos set in the block settings. [#52665]

### Changed
- Inline player: Draw the facade's play button like the player's and show the player's loading spinner from the click until the player has mounted. [#52574]
- Use the shared wp-build-polyfills helper to order the screen-ID alias around wp-build's generated enqueue check. [#52583]

### Fixed
- Exclude `wordpress-augmentations.d.ts` from published package. [#52650]
- Fix private video playback on sites using WPML. [#52659]
- Footer: Hide Products and Help links when My Jetpack is unavailable. [#52557]
- Inline player: Show the poster of private videos, and of videos the server could not look up, before they are played instead of a black box. [#52574]

## [0.51.1] - 2026-09-21
### Fixed
- Chapters: Explain which formatting requirements prevent chapters in video descriptions from being saved. [#52488]
- Dashboard: Restore the admin screen ID after the wp-build enqueue check. [#52471]

## [0.51.0] - 2026-09-18
### Added
- Add an inline player mode that loads the VideoPress player once per page instead of once per embedded frame. [#52244]
- Inline player: show each video's poster and load the player only when it is played. [#52011]
- Inline player mode: the block editor previews video blocks with the same shared player instead of one frame per block. [#52052]

### Changed
- Exclude source map files from the distributed package. [#52304]
- Update package dependencies. [#52187]
- Welcome modal: body copy stepped up to the design system's lg size with the lede in the same colour as the value cards, and the dialog now sits at true center. Library: the upload dropzone text matches the design system's empty state, and the header's Upload button steps aside while that dropzone is the only thing to upload into. [#52061]

### Fixed
- Admin: Keep the notice, video list and video card icons colored now that @wordpress/icons 16 draws them as strokes. [#52187]
- Dashboard: Keep the video editor footer at the bottom of the page. [#52489]

## [0.50.2] - 2026-09-15
### Added
- Add a "Learn more" support link to the admin page. [#52111]

### Changed
- Dashboard: Display video library thumbnails in a 16:9 aspect ratio. [#52318]
- Hide the VideoPress sidebar item when VideoPress is not active. [#52156]
- Inline player: Let the `jetpack_videopress_player_use_iframe` filter switch video blocks, shortcodes and embeds to the shared in-page player. [#52242]
- Update package dependencies. [#52200] [#52297]

### Fixed
- Fix selecting thumbnail frames from private videos and prefer browser-compatible video renditions. [#52158]
- Follow the admin color scheme for the support link. [#52222]

## [0.50.1] - 2026-09-09
### Changed
- Sidebar: Sort Jetpack menu items alphabetically, pinning My Jetpack to the top and external links and Settings to the bottom. [#52003]

## [0.50.0] - 2026-09-08
### Added
- Add a site-wide setting to turn off player preloading for every embed. [#51991]

### Changed
- Dashboard: Open the file picker directly from the welcome modal's Upload a video button, then land on the Library to follow the upload's progress. [#51791]
- Update package dependencies. [#51701]

### Fixed
- Avoid incorrect limits and upgrade prompts when site features cannot be loaded. [#52050]
- Dashboard: Make the welcome=1 review parameter reopen the welcome modal after it has been dismissed. [#51791]
- Fix the dashboard rendering blank on WordPress 7.0.x. [#51847]
- Playlist block: Wrap long unbroken video titles and decode HTML entities in titles on the front end. [#51849]
- Register the "Add to a post or page" default content handler when the Jetpack VideoPress module is active, not only when the standalone plugin is present. [#51996]

## [0.49.0] - 2026-09-01
### Added
- Dashboard: Give the empty Library an upload dropzone empty state. [#51717]
- Enable the chapters editor on all sites. [#51296]

### Changed
- Update package dependencies. [#51303] [#51802]

### Fixed
- Dashboard: Say when an upload failed because of a Jetpack connection problem, instead of only "Upload failed". [#51541]
- Dashboard: Show the Jetpack connection error notice on the modernized dashboard. [#51541]
- Video block: Say when an upload failed because of a Jetpack connection problem, instead of only "Failed to upload your video". [#51541]

## [0.48.0] - 2026-08-26
### Added
- Dashboard: Add a first-run onboarding modal. [#51520]
- Dashboard: Switch between the first-run and returning-user tab order from a single first-run state. [#51520]

### Changed
- Dashboard: Align the welcome modal with the design system: derive the media band's control colors from a ThemeProvider seed, use the dialog's own type scale, and the Jetpack brand token for the card icons. [#51567]
- Dashboard: Rebuild the welcome modal around the brand artwork band, replacing the two-tab layout. [#51520]

### Removed
- Minimum supported PHP version is now 7.4. [#51515]

### Fixed
- Dashboard: stop greeting people who already have videos as new when they arrive on a video link in a fresh browser. [#51520]
- Fix private video playback authorization for videos embedded through synced patterns and Video Playlist blocks, let private videos preview in the block editor canvas, load live metadata for private playlist entries for authorized viewers, and show a lock placeholder on playlist thumbnails of private videos the viewer cannot access. [#51569]
- Welcome modal: load the artwork behind the intro film instead of falling back to a flat colour. [#51520]

## [0.47.2] - 2026-08-25
### Added
- Video details: Move the add-to-content action into the page header, where it can now create a new page as well as a new post. [#51480]

### Changed
- Update dependencies. [#51456]
- Video details: Group the title, description and chapters into a single card, and show the title in the page heading as you type it. [#51480]
- Video details: Show the current thumbnail beside the control that replaces it, and give subtitles a section of their own. [#51480]
- Video details: Widen the screen and show the video's settings beside a preview of the video rather than below it. [#51480]

### Fixed
- Fix a timeout error when updating a video poster from the media library. [#51479]

## [0.47.1] - 2026-08-20
### Changed
- Update dependencies.

## [0.47.0] - 2026-08-19
### Added
- Add a Video Playlist block. [#51332]

### Changed
- Chapters editor: move the chapter list into a side panel beside the preview and timeline. [#51147]
- Update package dependencies. [#51399]

### Fixed
- Fix: Private VideoPress videos in synced patterns intermittently fail authorization by caching GUID lists at render time for fast O(1) lookup during token requests. [#51398]

## [0.46.0] - 2026-08-13
### Added
- Show the free-plan upgrade notice on the Library and Settings tabs once the free video upload has been used. [#51186]

### Changed
- Update package dependencies. [#51125]

## [0.45.0] - 2026-08-10
### Security
- Improve escaping of block attributes rendered into inline styles.
- Restrict the site information endpoint to administrators.
- Verify per-attachment permissions when uploading or promoting a video.
- Verify per-video access before issuing a playback token via the REST endpoint.
- Verify per-video permissions on the poster endpoint.
- Verify per-video permissions when updating video metadata.

### Added
- Chapters: Add an Editor tab with a Chapters tool to the video dashboard and a chapter manager modal in the block editor, behind a feature flag that is off by default. [#50986]

### Changed
- Dashboard: Update the admin page subtitle copy. [#51062]
- Update package dependencies. [#50509] [#51008]

### Fixed
- Dashboard: Fix the blank Library page on right-to-left locales caused by a missing RTL stylesheet. [#51111]
- Dashboard: Prevent a fatal error on the VideoPress page when the WordPress.com pricing request fails on a disconnected site. [#50986]
- Editor: Fix the age gate so the birth date can be submitted and lowering a video's rating removes the gate. [#51069]

## [0.44.0] - 2026-08-03
### Added
- Library: Allow selecting multiple video files from the Upload video button for bulk uploading. [#50794]

### Fixed
- Block: Fix selecting an existing local video from the media library on WordPress.com Simple (promote in place instead of the unreachable videopress/v1 upload), and stop the error screen's Retry from crashing when there is no file to restart. [#50844]
- Dashboard: Fix cramped spacing in the Chapters help modal and let long dialog content scroll. [#50968]
- Library: Allow multi-selecting local videos; Upload to VideoPress works as a bulk action and Delete covers local rows. [#50840]
- Load JS translation catalogs and stamp the package text domain on the wp-build dashboard bundles. [#50762]
- Video block: Keep preview-on-hover poster and title customization in sync with the player API. [#50702]

## [0.43.0] - 2026-07-27
### Added
- Admin menu: Keep the VideoPress item under the Jetpack menu when VideoPress is not active, linking to the My Jetpack page to activate it. [#50740]
- Library: Show an orientation indicator icon on each video in the dashboard library. [#50793]
- Allow promoting existing local videos to VideoPress on WordPress.com Simple via an in-process wpcom/v2 endpoint. [#50611]

### Changed
- Update package dependencies. [#50751] [#50753] [#50792]
- Make Library the default dashboard screen and move stats to a Stats tab. [#50698]

## [0.42.0] - 2026-07-20
### Added
- Library: Show live transcoding progress on processing videos after upload. [#50550]
- Library: Show live upload progress when uploading a video from the media library to VideoPress. [#50550]
- Make the modernized VideoPress dashboard fully functional on WordPress.com Simple: server-side library filtering (video-only, privacy, type), stats and settings rerouted to WPCOM-reachable endpoints, and storage/features queries gated off unmappable routes. [#50410]
- Play videos directly on the library's video details page via an embedded VideoPress player, replacing the static thumbnail. [#50511]
- Surface the modernized VideoPress dashboard on WordPress.com Simple sites (menu + boot), with a Simple-aware media-library mapping. [#50410]
- Video details: Show the video player while a video is processing, reporting live transcoding progress, instead of a static placeholder. [#50550]

### Changed
- Dashboard on WordPress.com Simple: Drop a redundant access-check branch and de-duplicate the wp-build dashboard load and menu-callback selection. [#50410]
- Dashboard on WordPress.com Simple: Filter the library on the server by privacy and VideoPress/local type, fixing truncated filtered results, inexact pagination totals, and the free-tier upload count. [#50410]
- Update package dependencies. [#50510] [#50529] [#50582]

### Fixed
- Dashboard: Show a retryable error notice when video stats fail to load, and stop the "still processing" library poll after 15 minutes. [#50410]
- Dashboard: Show the "make all videos private" toggle read-only on WordPress.com Simple and private Atomic sites, where the value is resolved server-side. [#50410]
- Fix "Could not obtain a VideoPress upload token" when setting a video thumbnail from a frame on WordPress.com Simple sites. [#50410]
- Fix "You do not have permission to upload files" when publishing or deleting a subtitle track from the VideoPress dashboard on WordPress.com Simple sites. [#50410]
- Fix VideoPress dashboard dialogs (thumbnail picker, chapters help) rendering behind the admin sidebar on WordPress.com. [#50410]

## [0.41.0] - 2026-07-13
### Added
- Captions: Add a shared manager for uploading, drafting, editing, publishing, and deleting caption tracks. [#49336]

### Changed
- Captions: Surface outcome and async error messages as snackbars, keeping only form-validation errors as an inline notice. [#50430]
- Media Library: Reuse the attachment title, description and caption for the VideoPress video when promoting a video with the "Upload to VideoPress" action, instead of only the file name. [#50427]

### Fixed
- Captions: Fix the caption manager failing to load on WordPress.com Simple sites by setting Webpack's public path explicitly. [#50417]
- Decode HTML entities in video titles so they no longer display as raw entities (e.g. `&#8217;`) in the dashboard library and video details header. [#50429]

## [0.40.0] - 2026-07-09
### Added
- Resumable video uploads are now verified as they arrive, instead of re-reading the whole file once the upload completes. [#50054]

### Changed
- Update package dependencies. [#49272]
- Update WPDS design tokens to the @wordpress/theme 0.16/0.17 names (see https://github.com/WordPress/gutenberg/blob/trunk/packages/theme/CHANGELOG.md#0160-2026-06-24 ). [#49272]

### Fixed
- Guard the block banner icon render with isValidElement so a non-element icon prop no longer trips the @wordpress/icons type check. [#49272]
- Load VideoPress Overview stats even when the Jetpack Stats module is inactive. [#50326]
- Fix the media library "Edit video details" link so it opens the modernized dashboard. Old links now redirect to the new location. [#50323]

## [0.39.0] - 2026-07-06
### Added
- Add presentation to the player iframe allow list to enable casting from embeds. [#50215]
- Add a site-level setting to turn off auto-generated subtitles. [#50014]

### Changed
- Dashboard: Release modernized VideoPress dashboard. [#49023]
- Internal: Enable real typechecking on the package. [#49205]
- Update package dependencies. [#50097] [#50183] [#50212]

## [0.38.2] - 2026-06-29
### Security
- Fix an issue where the media library Heartbeat handler exposed processing status for attachments the current user is not allowed to edit. [#49931]

### Changed
- Update package dependencies. [#49271]

## [0.38.1] - 2026-06-25
### Changed
- Defer loading the VideoPress REST API endpoint classes until a REST request is served, reducing the per-request PHP/opcache footprint. [#49806]
- Improve performance when receiving resumable video uploads. [#49666]
- Update package dependencies. [#49831]

## [0.38.0] - 2026-06-22
### Added
- Add a native Divi 5 module alongside the existing Divi 4 module, with configurable player settings and support for migrating legacy layouts. [#49669]
- Allow changing privacy (public, private, site default) for multiple videos at once from the new Library. [#49474]
- Show a "Deleting" progress state on library rows and the video details page during deletion. [#49558]

### Changed
- Update package dependencies. [#49631] [#49638] [#49691] [#49757]
- Persist Library view settings (layout, columns, sort, per-page) per-user across reloads. [#49475]

### Fixed
- Fix a WP Admin fatal error when using the VideoPress Divi extension with Divi Builder on PHP 8+. [#49668]
- Prevent PHP warnings for videos with incomplete metadata. [#49621]
- Add padding to the "Processing" badge in the video details view. [#49693]
- Truncate long video titles and filenames in the library grid and table, and clamp them in the video details breadcrumb. [#49561]

## [0.37.0] - 2026-06-15
### Added
- Add drag-and-drop video upload to the new library, with upload progress and a notice when the single-video plan limit is reached. [#49358]
- Open a video's details from the library grid by clicking the thumbnail or title, with a hover "Edit details" affordance and full keyboard support. [#49472]

### Changed
- Update package dependencies. [#49273] [#49492]

## [0.36.13] - 2026-06-08
### Changed
- Update dependencies. [#49354]
- Update package dependencies. [#49379]

### Fixed
- Fix admin page crash on video upload/delete when the free-plan upgrade nudge is shown. [#49340]
- Fix a TypeScript error in the library route's DataViews default layouts. [#49368]
- Restructure the free-plan upgrade notice into a balanced heads-up line, an upsell pitch, and a concise "Upgrade" button. [#49400]

## [0.36.12] - 2026-06-01
### Changed
- Exclude additional unneeded files from the Composer package. [#49014]
- Internal: Prepare types for React 19. [#49204]
- Update package dependencies. [#48404] [#49152]

### Fixed
- Fix the post-connection redirect so the modernized dashboard returns users to the VideoPress page instead of a 404. [#49168]

## [0.36.11] - 2026-05-25
### Changed
- Migrate dashboard tabs from default to minimal variant and align via the shared `jp-admin-page-tabs--minimal` wrapper modifier. [#48964]
- Update package dependencies. [#48405] [#49012]
- Replace internal `ContextualUpgradeTrigger` upgrade prompts with `@wordpress/ui` `Notice` composition. [#48909]

### Fixed
- Fix duplicate Jetpack logo rendering in the Edit Video page header. [#48962]
- Phan: Address `PhanPluginDuplicateConditionalNullCoalescing` violations. [#48887]

## [0.36.10] - 2026-05-19
### Added
- Add free-tier notice, disabled upload controls, and a storage meter to the modernized dashboard. [#48843]

### Changed
- Exclude development files from production builds. [#47365]

### Fixed
- Use the stored processing-completion timestamp for `finish_date_gmt` instead of the current time. [#48886]

## [0.36.9] - 2026-05-14
### Added
- Comment: Add a user-signed REST proxy for VideoPress stats and seeds the modernized dashboard's React initial state behind the existing modernization filter. [#48817]
- Comment: Add the modernized Overview screen behind the existing modernization filter. [#48682]
- Comment: Add the modernized Video details screen behind the existing modernization filter. [#48669]

### Changed
- Update package dependencies. [#48695] [#48696]

## [0.36.8] - 2026-05-11
### Added
- VideoPress: Add Library tab as a DataViews grid with table alternate and mocked uploads, all behind the existing modernization filter. [#48586]
- VideoPress: Add shared chrome with Overview/Library/Settings tabs and a working Restrict access toggle, all behind the existing modernization filter. [#48510]

### Changed
- Components: Use Link from `@wordpress/ui` instead of ExternalLink. [#48529]
- VideoPress: Remove translation wrappers from the "VideoPress" product name. [#48519]

### Fixed
- VideoPress: Fix the "Add new video" button disappearing on the admin dashboard after the first video is uploaded. [#48690]

## [0.36.7] - 2026-05-04
### Changed
- Components: migrate Tier 1 `jetpack-components` to `@wordpress/components` and `@wordpress/icons` (no user-facing change). [#48378]
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

### Fixed
- Avoid undefined property warning when video info has no privacy_setting. [#48379]
- Fix corrupt resumable uploads triggering a fatal error. [#48332]
- Fix runaway render loop on the admin library page when paginating on WordPress 7.0. [#48411]

## [0.36.6] - 2026-04-27
### Changed
- Update package dependencies. [#48302]
- VideoPress: Refine how the embedded post context is resolved when requesting playback tokens. [#48204]

### Fixed
- Fix PHP warning when video info lookup returns false on WordPress.com. [#48226]
- Fix upsell incorrectly shown to legacy Jetpack Security plan customers who have unlimited (not 1TB) VideoPress storage. [#48295]

## [0.36.5] - 2026-04-20
### Changed
- Admin dashboard: Migrate video storage meter and video thumbnail upload progress to @wordpress/components ProgressBar; drop unused progressBarClassName prop. [#48191]
- Adopt the shared Jetpack admin-page-layout mixin on the VideoPress admin page: pinned header, scrolling middle, pinned footer, no window-level scroll. [#48109]
- Swap the site-settings Video Privacy toggle to WordPress CheckboxControl for native rendering and accessibility. [#48175]
- Update package dependencies. [#48106] [#48126] [#48141]
- Video Thumbnail: Remove Jetpack color override on loading spinner. [#47317]

### Removed
- Remove unused custom Checkbox component and the hidden per-row selection UI that relied on it. [#48175]

### Fixed
- VideoPress Admin: Add padding around the Settings section, make the hero full width on medium screens, and remove an empty pagination placeholder below the video library. [#48131]

## [0.36.4] - 2026-04-16
### Fixed
- Fix block editor errors when used with Gutenberg 23.0.0+, where the SandBox component no longer defaults to same-origin. [#48117]

## [0.36.3] - 2026-04-15
### Security
- Ensure only users who can upload media can request VideoPress upload tokens via AJAX. [#47683]

### Changed
- Clean up postMessage bridge code: use specific targetOrigin values, add origin checks to message listeners, remove unused legacy token bridge, and add unit tests. [#47436]
- Update package dependencies. [#47907]

### Fixed
- Fix poster image not saving when selected during video upload. [#47725]
- Fix stuck loading state on video card after deleting a video. [#48107]

## [0.36.2] - 2026-04-10
### Changed
- Update package dependencies. [#47890]

## [0.36.1] - 2026-04-06
### Changed
- Update admin page footer design. [#47840]
- Update package dependencies. [#47870]

## [0.36.0] - 2026-03-30
### Changed
- Unify admin dashboard page header with admin-ui components. [#47641]
- Update package dependencies. [#47799]

## [0.35.6] - 2026-03-23
### Changed
- Update package dependencies. [#47684] [#47719]

### Fixed
- Auto-complete upload when user hasn't edited title or poster, and self-heal failed oEmbed cache. [#47356]

## [0.35.5] - 2026-03-16
### Changed
- Update dependencies. [#47472]

## [0.35.4] - 2026-03-09
### Changed
- Clean up REST API endpoint schemas to use proper JSON Schema types and constraints. [#47017]
- Migrate main admin page header to use unified AdminHeader component from jetpack-components. [#47313]
- Switch to Native TypeScript compiler based on Go. [#47375]
- Update package dependencies. [#47496] [#47499]

### Fixed
- Refresh VideoPress video thumbnails in the Media Library grid automatically after transcoding completes. [#47358]

## [0.35.3] - 2026-03-02
### Changed
- Update dependencies.

## [0.35.2] - 2026-02-26
### Changed
- Update package dependencies. [#47285] [#47288] [#47300] [#47309]
- Use `apiFetch` in GutenbergKit for token authentication middleware support. [#45254]

## [0.35.1] - 2026-02-23
### Changed
- Update package dependencies. [#47165] [#47173]

### Fixed
- Pass current user ID when deleting VideoPress videos on wpcom to fix activity log attribution. [#47204]
- Video block: Only intercept video file uploads when the VideoPress module is active. [#46894]

## [0.35.0] - 2026-02-16
### Added
- Tracks: Accept SRT subtitle files for upload alongside VTT. [#46978]

### Changed
- Update package dependencies. [#47099]

## [0.34.1] - 2026-02-10
### Changed
- Update package dependencies. [#47002]

## [0.34.0] - 2026-02-04
### Added
- Add email rendering support for the videopress/video block. [#46798]

### Changed
- Update package dependencies. [#46905]

### Fixed
- Clarify error messages when video uploads fail due to plan limitations. [#46668]
- Fix compatibility with Gutenberg 22.4 by removing invalid null timezone argument from dateI18n calls. [#46928]
- Fix upgrade notice incorrectly showing for A4A (Automattic for Agencies) VideoPress customers by using dynamic features API instead of hardcoded plan slugs. [#46835]
- Fix video query to only return VideoPress videos instead of all video types. [#46689]

## [0.33.4] - 2026-02-02
### Changed
- Update package dependencies. [#46854]

## [0.33.3] - 2026-01-26
### Changed
- Update dependencies. [#46741]

## [0.33.2] - 2026-01-19
### Changed
- Update package dependencies. [#46552] [#46647]

## [0.33.1] - 2026-01-12
### Changed
- Update package dependencies. [#46456] [#46512]

## [0.33.0] - 2025-12-22
### Changed
- Update package dependencies. [#46362] [#46363]
- Make Gutenberg block depend on Jetpack site connection instead of user connection. [#46274]

## [0.32.19] - 2025-12-15
### Changed
- Replace use of confusing `esc_js` with `wp_json_encode`. [#46229]
- Update package dependencies. [#46244]

## [0.32.18] - 2025-12-08
### Fixed
- Ensure proper flags are used with `json_encode()`. [#46092]

## [0.32.17] - 2025-12-01
### Changed
- Update package dependencies. [#46072] [#46143]

## [0.32.16] - 2025-11-21
### Changed
- Update package dependencies. [#46022]

### Fixed
- Phan: Address PhanPossiblyUndeclaredVariable violations. [#45911]

## [0.32.15] - 2025-11-18
### Changed
- Update dependencies.

## [0.32.14] - 2025-11-17
### Changed
- Update package dependencies. [#45915] [#45958]

## [0.32.13] - 2025-11-10
### Changed
- Replace icons removed from @wordpress/icons with alternatives. [#45760]
- Update package dependencies. [#45737] [#45756]

## [0.32.12] - 2025-11-03
### Changed
- Update package dependencies. [#45652]

## [0.32.11] - 2025-10-27
### Changed
- Internal updates.

## [0.32.10] - 2025-10-20
### Changed
- Update dependencies. [#45488]

## [0.32.9] - 2025-10-06
### Changed
- Update package dependencies. [#45334] [#45335]

## [0.32.8] - 2025-09-29
### Changed
- Update dependencies.

## [0.32.7] - 2025-09-22
### Changed
- Update dependencies.

## [0.32.6] - 2025-09-19
### Changed
- Update package dependencies. [#45173] [#45229]

## [0.32.5] - 2025-09-15
### Changed
- Update package dependencies. [#45127] [#45128]

## [0.32.4] - 2025-09-08
### Changed
- Update package dependencies. [#45027] [#45097]

## [0.32.3] - 2025-09-01
### Changed
- Update dependencies.

## [0.32.2] - 2025-08-25
### Changed
- Update package dependencies. [#44899]

## [0.32.1] - 2025-08-18
### Added
- Add `typecheck` placeholder script (to be implemented). [#44795]

## [0.32.0] - 2025-08-14
### Changed
- Update package dependencies. [#44701]
- VideoPress: Include VideoPress editor state in REST API requests. [#44616]

## [0.31.2] - 2025-08-11
### Changed
- Update dependencies. [#44673]
- Update package dependencies. [#44677]

### Fixed
- I18n: Improve context hints in comments for translators. [#44686]

## [0.31.1] - 2025-08-05
### Fixed
- Prevent PHP fatal if URL is not a string. [#44619]

## [0.31.0] - 2025-08-04
### Changed
- My Jetpack: Unify the user connection flow with a unified screen. [#44469]
- Update dependencies. [#44551]

## [0.30.6] - 2025-07-28
### Changed
- Internal updates.

## [0.30.5] - 2025-07-21
### Changed
- Update package dependencies. [#44356]

## [0.30.4] - 2025-07-14
### Changed
- Update package dependencies. [#44217] [#44219]

## [0.30.3] - 2025-07-07
### Changed
- Update package dependencies. [#44148] [#44151]

### Fixed
- VideoPress: Fix PHP fatals in `class-initializer.php`. [#44169]
- VideoPress: Fix video row action button clickability by properly hiding stats on hover. [#44167]

## [0.30.2] - 2025-06-30
### Changed
- Internal updates.

## [0.30.1] - 2025-06-24
### Changed
- Update dependencies.

## [0.30.0] - 2025-06-23
### Changed
- Scripts: Change imports for hosting checks. [#43972]
- Update package dependencies. [#44020] [#44040]

### Fixed
- Autoloader: Prevent double slash in autoloader path. [#44030]

## [0.29.6] - 2025-06-16
### Changed
- Update package dependencies. [#43892] [#43951]

### Fixed
- Prevent PHP warning when rendering blocks. [#43890]

## [0.29.5] - 2025-06-10
### Changed
- Update dependencies. [#43878]

## [0.29.4] - 2025-06-05
### Changed
- Update package dependencies. [#43718] [#43734] [#43766]

## [0.29.3] - 2025-06-02
### Changed
- Update package dependencies. [#43710] [#43711]

### Fixed
- Catch PHP notices when handling unexpected data types. [#43728]

## [0.29.2] - 2025-05-26
### Changed
- Update package dependencies. [#43516] [#43578]

## [0.29.1] - 2025-05-19
### Changed
- Update package dependencies. [#43398]

## [0.29.0] - 2025-05-12
### Changed
- Stable release management: Do not ship source files. [#43310]
- Update package dependencies. [#43400]
- Use functions from the `@automattic/number-formatters` package. [#42864]

## [0.28.4] - 2025-05-05
### Changed
- Update package dependencies. [#43320] [#43326] [#43355]

### Fixed
- Linting: Address final rules in WordPress Stylelint config. [#43296]
- Linting: Do additional stylesheet cleanup. [#43247]
- Prevent PHP warnings when post is invalid. [#43288]

## [0.28.3] - 2025-04-28
### Fixed
- Linting: Fix more Stylelint violations. [#43213]
- My Jetpack: Fix TypeScript type checking and the corresponding errors. [#43205]

## [0.28.2] - 2025-04-21
### Changed
- Editor extensions: Handle status of the VideoPress module when the Jetpack plugin is active. [#40209]

## [0.28.1] - 2025-04-14
### Fixed
- Linting: Clean up various Stylelint violations. [#43010]
- Linting: Format SCSS imports consistently. [#43018]
- Linting: Update stylesheets to use WordPress rules for colors. [#42920]

## [0.28.0] - 2025-04-07
### Added
- Replace video embed with VideoPress block in Media & Text block. [#42522]

### Changed
- Linting: First pass of style coding standards. [#42734]
- Update package dependencies. [#42762] [#42809]

## [0.27.6] - 2025-03-31
### Fixed
- Admin Menu: Ensure Akismet menu item shows alongside standalone plugin menus. [#42776]
- Components: Update controls to prevent more deprecation notices. [#42677]
- Fix admin panel header component layout. [#42614]
- Preserve search query when navigating back from video details page. [#42612]

## [0.27.5] - 2025-03-24
### Changed
- Update dependencies. [#42564]

### Fixed
- Components: Prevent deprecation notices by adding `__next40pxDefaultSize` to controls. [#42576]

## [0.27.4] - 2025-03-18
### Changed
- Update package dependencies. [#42509] [#42511]

## [0.27.3] - 2025-03-17
### Fixed
- VideoPress Block: Fix broken undo functionality. [#42332]

## [0.27.2] - 2025-03-12
### Added
- Provide connection data to footer component. [#42000]

### Fixed
- VideoPress: Upload all files when video and non-video files are drag-and-dropped. [#42312]

## [0.27.1] - 2025-03-10
### Fixed
- Handle case when the URL doesn't contain VideoPress GUID. [#42237]
- CSS: Add missing space between CTAs. [#42237]
- VideoPress: Add margins within tracks control modal to ensure space between elements. [#42075]

## [0.27.0] - 2025-03-03
### Added
- VideoPress: Add title to the attachment details view. [#42023]

### Changed
- Update package dependencies. [#42163]

## [0.26.0] - 2025-02-24
### Changed
- Update package dependencies. [#41955]

### Fixed
- Code: Prevent dynamic class properties. [#41857]
- Fix flex position for videos inside row blocks. [#41789]
- Use one single checkbox component. [#41853]

## [0.25.12] - 2025-02-17
### Fixed
- Prevent deprecation notices on PHP 8. [#41733]

## [0.25.11] - 2025-02-11
### Changed
- Update dependencies.

## [0.25.10] - 2025-02-10
### Changed
- Update package dependencies. [#41491] [#41577]

### Fixed
- VideoPress: Fix warnings for videos with no prior metadata. [#41639]

## [0.25.9] - 2025-02-03
### Changed
- Update package dependencies. [#41286]

### Fixed
- Code: Remove extra params on function calls. [#41263]

## [0.25.8] - 2025-01-27
### Fixed
- VideoPress: Fix issue with VideoPress block with 0 height and width. [#41319]

## [0.25.7] - 2025-01-20
### Changed
- Code: Use function-style exit() and die() with a default status code of 0. [#41167]
- Updated package dependencies. [#41099]

### Fixed
- Fix VideoPress block line-height. [#41102]

## [0.25.6] - 2025-01-06
### Changed
- Updated dependencies. [#40709]
- Updated package dependencies. [#40705] [#40784] [#40797] [#40798] [#40810] [#40830] [#40841] [#40844]

## [0.25.5] - 2024-12-16
### Changed
- Updated package dependencies. [#40564]

### Fixed
- Fixed lints following ESLint rule changes for TS [#40584]

## [0.25.4] - 2024-12-09
### Changed
- Updated package dependencies. [#40363]

## [0.25.3] - 2024-12-02
### Changed
- Updated @wordpress/editor to the latest version. [#40373]

## [0.25.2] - 2024-11-26
### Changed
- Update dependencies.

## [0.25.1] - 2024-11-25
### Changed
- Updated package dependencies. [#40258] [#40286] [#40288]

### Fixed
- Fixed TS errors following @wordpress/editor update [#40291]

## [0.25.0] - 2024-11-18
### Removed
- General: Update minimum PHP version to 7.2. [#40147]

## [0.24.17] - 2024-11-11
### Changed
- Updated package dependencies. [#39999] [#40000] [#40060]

## [0.24.16] - 2024-11-04
### Added
- Enable test coverage. [#39961]

## [0.24.15] - 2024-10-29
### Changed
- Components: Add __nextHasNoMarginBottom to BaseControl-based components, preventing deprecation notices. [#39877]

## [0.24.14] - 2024-10-28
### Changed
- Admin: Changed initialization load order for menu items to prevent translation error. [#39841]
- Updated package dependencies. [#39910]

## [0.24.13] - 2024-10-21
### Changed
- Update dependencies. [#39781]

## [0.24.12] - 2024-10-14
### Added
- Add tracks to connection banner. [#39732]

### Changed
- Only include `wp-polyfill` as a script dependency when needed. [#39629]
- Updated package dependencies. [#39669] [#39707]

### Fixed
- Fix bug where connection banner was showing in P2s and other atomic/simple sites [#39667]

## [0.24.11] - 2024-10-07
### Changed
- Update connection nudge for VideoPress connection banner in blocks. [#39628]
- Updated package dependencies. [#39594]

### Fixed
- VideoPress: fix thumbnail update bug that showed the old thumbnail for a couple seconds on the details page. [#39631]

## [0.24.10] - 2024-09-30
### Changed
- Update dependencies. [#39528]

## [0.24.9] - 2024-09-23
### Changed
- Update dependencies.

## [0.24.8] - 2024-09-16
### Changed
- Updated package dependencies. [#39332]

## [0.24.7] - 2024-09-10
### Changed
- Updated package dependencies. [#39302]

## [0.24.6] - 2024-09-09
### Changed
- Updated package dependencies. [#39278]

## [0.24.5] - 2024-09-05
### Changed
- Updated package dependencies. [#39176]

### Fixed
- Fix translation issue with VideoPress data [#39242]

## [0.24.4] - 2024-09-02
### Changed
- Admin menu: change order of Jetpack sub-menu items [#39095]
- Updated package dependencies. [#39111]

## [0.24.3] - 2024-08-26
### Added
- Add context switching to videopress card from yearly views to monthly views [#38979]

### Changed
- Updated package dependencies. [#39004]

## [0.24.2] - 2024-08-21
### Changed
- Internal updates.

## [0.24.1] - 2024-08-19
### Added
- Add value to active card state on VideoPress My Jetpack card. [#38812]

### Changed
- Updated package dependencies. [#38893]

### Fixed
- Lossless image optimization for images (should improve performance with no visible changes). [#38750]

## [0.24.0] - 2024-08-15
### Changed
- Updated package dependencies. [#38665]
- VideoPress: upload error handler to hint the user something's gone wrong [#38769]
- VideoPress: update tus client library to 4.1.0 [#38821]

## [0.23.31] - 2024-08-12
### Added
- React 19 compatibility: Making sure useRef includes an argument. [#38765]

### Removed
- Tests: Removed react-test-renderer. [#38755]

## [0.23.30] - 2024-08-05
### Changed
- Fixup versions [#38612]
- React: Changing global JSX namespace to React.JSX [#38585]

## [0.23.29] - 2024-07-29
### Changed
- Update dependencies. [#38558]

## [0.23.28] - 2024-07-22
### Changed
- Update dependencies. [#38402]

## [0.23.27] - 2024-07-08
### Changed
- Updated package dependencies. [#38132]

## [0.23.26] - 2024-06-24
### Changed
- Update dependencies. [#37979]

## [0.23.25] - 2024-06-17
### Changed
- Updated package dependencies. [#37779] [#37796]

## [0.23.24] - 2024-06-10
### Changed
- Change codebase to use clsx instead of classnames. [#37708]
- Updated package dependencies. [#37669]

## [0.23.23] - 2024-06-03
### Changed
- Internal updates.

## [0.23.22] - 2024-05-20
### Changed
- Updated package dependencies. [#37379] [#37380] [#37382]

### Fixed
- VideoPress: Fix localization of block text. [#37360]

## [0.23.21] - 2024-05-13
### Changed
- Update dependencies. [#37280]

## [0.23.20] - 2024-05-07
### Fixed
- Sanitize the preload value for video shortcodes and blocks. [#37271]

## [0.23.19] - 2024-05-06
### Added
- Add missing package dependencies. [#37141]

### Changed
- Updated package dependencies. [#37147] [#37148] [#37160]

## [0.23.18] - 2024-04-29
### Changed
- Update button's prop to match latest changes in WordPress 6.5. [#36318]

## [0.23.17] - 2024-04-25
### Fixed
- Set correct `textdomain` in `block.json`. [#37057]

## [0.23.16] - 2024-04-22
### Changed
- Bump VideoPress block API version. [#36864]

## [0.23.15] - 2024-04-11
### Changed
- Update dependencies.

## [0.23.14] - 2024-04-08
### Changed
- Updated package dependencies. [#36756] [#36760] [#36761]

## [0.23.13] - 2024-04-02
### Changed
- Updated package dependencies. [#36665]

## [0.23.12] - 2024-03-27
### Changed
- Updated package dependencies. [#36539, #36585]

## [0.23.11] - 2024-03-25
### Changed
- Internal updates.

## [0.23.10] - 2024-03-14
### Changed
- Internal updates.

## [0.23.9] - 2024-03-12
### Changed
- Updated package dependencies. [#36325]

### Fixed
- REST requests: avoid potential warnings with custom objects. [#36315]

## [0.23.8] - 2024-03-07
### Changed
- Update to the most recent version of the @automattic/calypso-color-schemes package. [#36187]

## [0.23.7] - 2024-03-04
### Changed
- Updated package dependencies.

## [0.23.6] - 2024-03-01
### Fixed
- Block: display the right message when user is not connected on a site using the standalone plugin. [#35995]

## [0.23.5] - 2024-02-27
### Changed
- Update dependencies.

## [0.23.4] - 2024-02-22
### Changed
- Updated package dependencies. [#35793]

## [0.23.3] - 2024-02-19
### Changed
- Internal updates.

## [0.23.2] - 2024-02-13
### Changed
- Updated package dependencies. [#35608]

## [0.23.1] - 2024-02-12
### Fixed
- Fixed various PHP warnings in PHP 8.1+ [#35551]

## [0.23.0] - 2024-02-05
### Changed
- Updated package dependencies.
- Use blog ID instead of site slug in checkout URL. [#34996]

## [0.22.4] - 2024-01-29
### Changed
- Update dependencies.

## [0.22.3] - 2024-01-22
### Fixed
- Memberships: Removed the use of non-existent class Token_Subscription_Service [#34999]

## [0.22.2] - 2024-01-18
### Changed
- Minor internal updates.

## [0.22.1] - 2024-01-18
### Changed
- Update dependencies.

## [0.22.0] - 2024-01-08
### Changed
- Remove unused logic from the modules store. [#34835]
- Updated useModuleStatus hook to use module_status redux store. [#34845]

## [0.21.7] - 2024-01-04
### Changed
- Updated package dependencies. [#34815] [#34816]

## [0.21.6] - 2023-12-25
### Changed
- Internal updates.

## [0.21.5] - 2023-12-20
### Changed
- Updated package dependencies. [#34694]

### Fixed
- Updated name of Abstract_Token_Subscription_Service [#34723]

## [0.21.4] - 2023-12-06
### Changed
- Updated package dependencies. [#34416]

## [0.21.3.1] - 2023-12-20
### Fixed
- Updated name of Abstract_Token_Subscription_Service [#34723]

## [0.21.3] - 2023-12-03
### Changed
- Updated package dependencies. [#34411] [#34427]

## [0.21.2] - 2023-11-24

## [0.21.1] - 2023-11-21
### Changed
- Replaced usage of strpos() with str_contains(). [#34137]

## [0.21.0] - 2023-11-20
### Changed
- Replaced usage of strpos() with str_starts_with(). [#34135]
- Updated required PHP version to >= 7.0. [#34192]
- Clarified video preview poster image selection notice in the VideoPress uploader. [#32948]

### Fixed
- Enqueued token-bridge script when processing videopress shortcode. [#34121]
- Fixed interaction with memberships and VideoPress privacy. [#34189]

## [0.20.2] - 2023-11-14
### Changed
- Updated package dependencies. [#34093]

## [0.20.1] - 2023-11-13
### Changed
- Updated dependencies.

## [0.20.0] - 2023-11-08
### Added
- Added support for gated content in VideoPress. [#32154]

## [0.19.3] - 2023-11-03
### Changed
- Updated package dependencies. [#33904]

## [0.19.2] - 2023-10-30
### Fixed
- VideoPress: Add ThemeProvider to Dropdown and Popover components. [#33825]

## [0.19.1] - 2023-10-24

- Updated package dependencies.

## [0.19.0] - 2023-10-23
### Changed
- Use register_block_type and block.json to handle the block's scripts properly and fix assets being loaded when block is not present. [#33701]

## [0.18.0] - 2023-10-19
### Changed
- Move ProgressBar component to the shared `@automattic/jetpack-components` package. [#33054]
- Revert changes on #33394 #33036 and #33042 - Those changes won't properly handle VP block assets on feeds/query loops [#33672]
- Updated package dependencies. [#33687]

## [0.17.6] - 2023-10-17
### Security
- Escape VideoPress attributes [#33637]

### Changed
- Updated package dependencies. [#33646]

## [0.17.5] - 2023-10-16
### Changed
- Updated package dependencies. [#33429, #33584]

### Fixed
- VideoPress: Handle block registration in the REST API request context. [#33565]

## [0.17.4] - 2023-10-10
### Changed
- Updated package dependencies. [#33428]

## [0.17.3] - 2023-10-03
### Fixed
- Use a try/catch when calling get_the_content to avoid fatals. See: https://github.com/Automattic/jetpack/issues/33284 [#33394]

## [0.17.2] - 2023-09-28
### Added
- Add error handling for .vtt track files upload process [#33249]

### Changed
- Use WordPress `str_starts_with` polyfill. [#33288]

## [0.17.1] - 2023-09-25
### Fixed
- Add bi-yearly constants for complete and videopress in config. [#33095]

## [0.17.0] - 2023-09-19
### Changed
- Add VideoPress assets enqueuing logic after the revert c9fa94de7886af75b65b8c75e642fb529144eb31 (reverted d5ca47d8de53df832e67ac8b9d6bda3663c3e8df). This time P2s should not be affected. [#33042]
- This reverts changes introduced by d5ca47d8de53df832e67ac8b9d6bda3663c3e8df as we discovered an issue with P2s [#33038]
- Updated Jetpack submenu sort order so individual features are alpha-sorted. [#32958]

## [0.16.0] - 2023-09-13
### Changed
- Defer assets enqueuing for non block themes as those seem to be loading the assets on every page [#32680]
- Updated package dependencies. [#33001]

### Fixed
- Add bi-yearly constants for complete and videopress in config [#32998]

## [0.15.3] - 2023-09-11
### Changed
- General: remove WP 6.1 backwards compatibility checks [#32772]

### Fixed
- Ensures the appropriate scripts are enqueued to support private VideoPress videos rendered by the VideoPress Divi module [#32650]

## [0.15.2] - 2023-09-04
### Changed
- Updated package dependencies. [#32803] [#32804]

## [0.15.1] - 2023-08-23
### Changed
- Updated package dependencies. [#32605]

## [0.15.0] - 2023-08-21
### Changed
- Update icons of Jetpack blocks [#32568]
- Use the new method to render Connection initial state. [#32499]

### Fixed
- Fix false values not working on shortcodes [#32541]

## [0.14.13] - 2023-08-09
### Added
- Added comment note about IS_WPCOM. [#32136]

### Changed
- Updated package dependencies. [#32166]

## [0.14.12] - 2023-08-01
### Added
- VideoPress: handle uploading video files when dropping in the editor canvas. [#32084]

### Removed
- VideoPress: Remove HTML support. [#32123]

## [0.14.11] - 2023-07-25
### Changed
- Updated package dependencies. [#31923] [#31999] [#32040]

### Fixed
- Fix some minor issues in Jetpack plugin codebase [#31684]

## [0.14.10] - 2023-07-17
### Changed
- Updated package dependencies. [#31872]

## [0.14.9] - 2023-07-11
### Changed
- Updated package dependencies. [#31785]

## [0.14.8] - 2023-07-05
### Changed
- Updated package dependencies. [#31659] [#31661]
- Update storybook mdx to use `@storybook/blocks` directly rather than `@storybook/addon-docs`. [#31607]

## [0.14.7] - 2023-06-23
### Changed
- Updated package dependencies. [#31468]

## [0.14.6] - 2023-06-12
### Added
- RNMobile: Display no title and no description placeholder for not belonged videos [#31134]

## [0.14.5] - 2023-06-06
### Changed
- Updated package dependencies. [#31129]

### Fixed
- Fixes VideoPress ajax calls on wp.com [#30947]

## [0.14.4] - 2023-05-22
### Added
- RNMobile: Disable VideoPress settings if video does not belong to the site [#30759]

### Changed
- PHP8 compatibility updates. [#30715]

## [0.14.3] - 2023-05-15
### Changed
- Refactor Pressable component for the Android embed overlay [#30654]
- VideoPress block: Disable debug logs when running unit tests [#30540]

### Fixed
- RNMobile: Turn off autoplay if poster hover effect's active [#30663]
- Use native embed WebView for the VideoPress editor preview on Android [#30521]

## [0.14.2] - 2023-05-11
### Added
- VideoPress block: Added test IDs to query elements in integration tests [#30486]

### Fixed
- Fixed player loading screen on Android [#30411]

## [0.14.1] - 2023-05-08
### Added
- VideoPress: add a Notice when trying to edit a video that doesn't belong to the site [#30443]
- VideoPress: Add a wpcom/v2/videopress `check-ownership` endpoint [#30427]
- VideoPress: create VideoPress video block when pasting URLs [#30463]
- VideoPress: dont allow editing video data when the video doesn't belong to the site [#30438]
- VideoPress: introduce helper function to get VideoPress video block attributes from URL [#30484]

### Changed
- VideoPress: hide core/embed core, VideoPress variation, when video block is available [#30467]
- VideoPress: pick video block attrs from URL when pasting/inserting [#30488]

### Fixed
- VideoPress: fix disabling Privacy and rating panel [#30471]
- VideoPress: Fix JITM layout on video edit page [#30465]

## [0.14.0] - 2023-05-02
### Added
- Adds Divi Builder Compatibility for VideoPress. [#28193]

### Changed
- Updated package dependencies.
- VideoPress: change the connection message when the Jetpack VideoPress module is not active [#30345]
- VideoPress: enqueue token bridge file in the front-end only when required [#30156]
- VideoPress: fix playing state of poster mini-player [#30383]
- VideoPress: move video frame poster to production [#30384]
- VideoPress: update Preview On Hover to the IFrame API updates [#30335]

### Fixed
- Update the embed loading styles and usage [#30251]
- VideoPress: set Preview On Hover player initial state only when it's enabled [#30380]

## [0.13.10] - 2023-05-01
### Changed
- Internal updates.

## [0.13.9] - 2023-04-25
### Added
- VideoPress: add is_videopress_url() helper function [#30142]
- VideoPress: add play button when the video block show controls and Preview On Hovwer is enabled [#30224]
- VideoPress: autoplay video also when Preview On Hover is enabled [#30181]
- VideoPress: integrate video poster with Preview On Hover effect [#30184]
- VideoPress: return the player control after user interaction [#30165]
- VideoPress block: Sync metadata when post is manually saved on native [#30131]

### Changed
- Updated package dependencies. [#30015]
- VideoPress: change max duration of the Preview On Hover effect to ten seconds [#30183]
- VideoPress: enqueue IFrame API file based on the embed_oembed_html filter [#30154]
- VideoPress: fix visual issue in the poster integration with Preview On Hover [#30208]
- VideoPress: iterated over autoplay + PreviewOnHover effect [#30214]
- VideoPress: Move out from Stats class [#30194]
- VideoPress: playback at beginning when Preview On Hover is enabled [#30234]

### Removed
- VideoPress: Remove poster frame update on preview play [#30217]

### Fixed
- Fix native player aspect ratio after uploading a video [#30071]
- VideoPress: Pause poster preview video when necessary [#30123]
- VideoPress block: Cover case of GUID being empty after upload finish. [#30130]
- VideoPress block: Fix blocking state when stopping an upload [#30244]
- VideoPress block: Stop saving HTML markup representation. [#30134]

## [0.13.8] - 2023-04-17
### Added
- VideoPress: add Utils PHP class [#30033]
- VideoPress: remove duplicated code when saving video block [#29993]
- VideoPress: Update poster frame by playing preview video [#30022]
- VideoPress block: Add support for fetching VideoPress metadata on native. [#29997]
- VideoPress block: Implement metadata syncing on native [#29996]

### Changed
- Refactor native Player component to handle the embed preview [#30062]
- Updated package dependencies. [#30019]
- VideoPress: do not save video block representation [#30081]
- VideoPress: render VideoPress video block 100% dynamically [#30036]
- VideoPress block: Migrate native TS files to JS files. [#29894]

### Fixed
- Disable zoom on native player [#30020]
- VideoPress: check guid attribute before to get the VideoPress video url [#30090]
- VideoPress: fix helper VideoPress function when generating URL [#30035]
- VideoPress: Fix minimum starting point for preview on hover feature with very short videos [#29994]
- VideoPress: fix setting front-end css file issue for the VideoPress video block [#30016]

## [0.13.7] - 2023-04-10
### Added
- Add Jetpack Autoloader package suggestion. [#29988]
- VideoPress: Add fallback for experimental features for hover preview [#29974]
- VideoPress: add help to the "Starting point" range control [#29950]
- VideoPress: add marksEvery to the TimestampControl component [#29955]
- VideoPress block: Add token to play private videos. [#29933]

### Changed
- VideoPress: Do not force-enable the Stats module inside the VideoPress plugin. [#29966]
- VideoPress: expose the Preview On Hover data dynamically [#29939]
- VideoPress: set video player position according to "starting point" and "duration" [#29954]
- VideoPress: support tooltip in TimestampControl component [#29967]
- VideoPress: turn playback "controls" off when pOH feature is enabled [#29949]
- VideoPress block: Divide poster functionality from the useSyncMedia hook into a smaller hook. [#29973]

## [0.13.6] - 2023-04-05
### Added
- VideoPress: change the way to propagate the Preview On Hover data [#29912]
- VideoPress: check if beta extensions are enabled when saving VideoPress video block [#29926]
- VideoPress: enqueue the VideoPress IFrame API asset file [#29912]
- VideoPress: first previewOnHover implementation in the front-end [#29912]
- VideoPress block: Add native version of `getMediaToken` function to fetch the VideoPress token. [#29756]

### Changed
- VideoPress: update URL and add version when enqueuing VideoPress IFrame API file [#29923]

### Fixed
- VideoPress: Add empty native version of `PosterPanel` component. [#29943]
- VideoPress: Fix minimum loop duration and default hover values [#29925]

## [0.13.5] - 2023-04-04
### Added
- Add video caption to native player [#29765]
- VideoPress: Added stats endpoint to fetch the data to be featured on the My Jetpack screen. [#29785]
- VideoPress: Add video duration to block attributes [#29788]
- VideoPress: Add video preview on hover options to poster and preview panel [#29781]
- VideoPress: Persist hover preview values on markup for video block [#29883]
- VideoPress: play/pause video when previewOnHover is enabled [#29790]
- VideoPress: replace local state by using block attributes for the PreviewOnHover feature [#29807]
- VideoPress: support autoplay playback option when previewOnHover is enabled [#29816]

### Changed
- Updated package dependencies. [#29854, #29857]
- VideoPress: avoid using local state to deal with previewOnHover data [#29821]
- VideoPress: Change hover preview loop duration component to Timestamp control and fix default values [#29819]
- VideoPress: extract, create and expose usePlayerReady() hook [#29777]
- VideoPress: Fix the permission check for the VideoPress stats APIs, to check for manage_options capability. [#29820]
- VideoPress: handle limit-loop duration of the previewOn based on starting point [#29876]
- VideoPress: handle max value of the TimestampControl component [#29852]
- VideoPress: pause player when previewOnHover enables [#29843]
- VideoPress: pick duration from block attribute instead of listening player client [#29830]
- VideoPress: playback video into the boundaries defined the previewOnHover [#29892]
- VideoPress: store and control TimestampControl value externally [#29828]
- VideoPress block: Refactor useSyncMedia hook [#29898]

### Fixed
- Disable autoplay in the native editor [#29823]
- VideoPress: fix debounced callback TimestampControl issue [#29850]
- VideoPress: Retry video data fetch if data is not fully available yet [#29907]
- VideoPress block: Address the case of closing/re-opening post with an ongoing video upload. [#29690]

## [0.13.4] - 2023-04-03
### Changed
- Internal updates.

## [0.13.3] - 2023-03-29
### Added
- VideoPress: generate video image when selecting poster from frame [#29738]
- VideoPress: handle poster image generation state [#29746]

### Changed
- VideoPress: use WP COM API to generate poster image for simple sites [#29761]

## [0.13.2] - 2023-03-27
### Added
- Add basic native supported player [#29478]
- VideoPress: Added Stats module to the list of enabled modules for the standalone VP plugin. [#29668]
- VideoPress: add frame selector to Poster panel [#29688]
- VideoPress: store poster data into video block attribute [#29718]
- VideoPress block: Add Privacy and Rating panel to native block's settings. [#29477]
- VideoPress block: Add replace functionality for the native version of the block. [#29662]

### Changed
- VideoPress: trigger video events to client via player-bridge [#29617]
- VideoPress: tweak and rename poster panel title [#29711]
- VideoPress block: Tweak the label for the "Playback Bar Color" setting for clarity [#29625]

### Fixed
- Avoid conflicts with Better Click To Tweet plugin [#29681]
- VideoPress: fix computing decimal part in the TimestampControl component [#29629]
- VideoPress: Fix TimestampControl input width and mobile UI [#29639]
- VideoPress block: Fix for the case when video upload finishes outside the editor (iOS only). [#29620]
- VideoPress block: Get VideoPress GUID from a different metadata property in iOS. [#29612]

## [0.13.1] - 2023-03-22
### Added
- VideoPress: add decimalPlaces to the TimestampControl component [#29594]
- VideoPress block: Add playback bar color settings to native settings. [#29567]
- VideoPress block: Add playback panel to native block's settings. [#29457]

### Changed
- VideoPress: polish TimestampControl component styles [#29601]

### Fixed
- VideoPress block: Fix inserting item from media library. [#29476]

## [0.13.0] - 2023-03-20
### Added
- VideoPress: add async helper fn to request video poster [#29494]
- VideoPress: add disabled and autoHideTimeInput props to TimestampControl component [#29449]
- VideoPress: add helper function to request update the VideoPress video poster [#29487]
- VideoPress: add label and help properties support for the TimestampControl component [#29454]
- VideoPress block: Adds basic upload functionality to native version. [#29461]

### Changed
- Consolidate VideoPreview type [#29447]
- General: update deprecated core prop [#29463]
- Replace placeholder with loading placeholder component from js-packages [#29271]
- Updated package dependencies. [#29471] [#29480]
- VideoPress: delay Done button activation to mitigate the chance of a race condition when saving the post too fast. [#29493]
- VideoPress: get rid of script const / component prop [#29466]
- VideoPress: Update comment on deprecated prop to mark it for later change [#29541]
- VideoPress block: Add details panel to native block's settings. [#29283]
- VideoPress block: Handle failed uploads. [#29511]

### Removed
- VideoPress: Remove storage meter for atomic sites [#29446]

### Fixed
- VideoPress: Add check to remove tracks from previous video after replacement on block [#29488]
- VideoPress: Fix video details form change detection [#29519]
- VideoPress: Fix video library displaying arbitrary video in first page [#29523]
- VideoPress block: Only open upload options automatically when the block is inserted from the block inserter menu. [#29515]

## [0.12.1] - 2023-03-13
### Added
- VideoPress: Add download button to video details page [#29403]
- VideoPress: add fineAdjusment to TimestampControl component [#29439]
- VideoPress: add story for PosterPanel component [#29398]
- VideoPress: first approach of TimestampControl component [#29358]

### Changed
- VideoPress: add Range control to the Timestamp control component [#29368]
- VideoPress: Move is_private and private_enabled_for_site fields to the jetpack_videopress property on the media endpoint response. [#29404]
- VideoPress: Separate loading states in video details page and disable redirect on save [#29369]
- VideoPress: set video URL based on the video privacy [#29389]
- VideoPress: Update isPrivate video property on state after privacy changes. [#29421]
- VideoPress block: Add settings toggle to native block. [#29248]

### Fixed
- VideoPress: Fix filename with token [#29395]
- VideoPress: Fix video URL available to copying in video details page [#29370]

## [0.12.0] - 2023-03-08
### Added
- VideoPress: add caption control to video block toolbar [#29233]
- VideoPress: add chapters generation from description to dashboard [#29155]
- VideoPress: add story for the Banner component [#29296]
- VideoPress: add support to "private" as site default privacy on public Atomic sites. [#29104]
- VideoPress: Add video delete action to details page [#29161]
- VideoPress: Disable the video's privacy toggle on the VideoPress dashboard for private Atomic sites. [#29169]

### Changed
- Add usePreview hook [#29164]
- Updated package dependencies. [#29216]
- VideoPress: rewrite player by using TypeScript [#29226]

### Fixed
- VideoPress: fix requesting video data on Simple sites [#29261]

## [0.11.0] - 2023-02-28
### Added
- Added support for the `preload` or `preloadcontent` attribute to the VideoPress shortcode. [#28865]
- VideoPress: add a note about __experimentalGroup InspectorControls property [#29152]
- VideoPress: add player-bridge. Update player loading state [#29057]
- VideoPress: add Poster panel to video block sidebar [#29150]
- VideoPress: move the Playback Bar color panel into the colors panel group [#29054]
- VideoPress: set poster height in block sidebar based on video ratio [#29173]

### Changed
- Updated package dependencies. [#29117]
- VideoPress: tweak Remove poster button [#29157]

### Removed
- VideoPress: removed deprecated wp-block-bridge lib [#29107]
- VideoPress: remove uploading image for video poster when uploading video [#29183]

## [0.10.12] - 2023-02-20
### Added
- VideoPress: flush token when the requester retries [#28930]
- VideoPress: improve requesting data for private videos [#28797]
- VideoPress: propagate custom CSS from VideoPress video block to core/embed when transforming block [#29035]

### Changed
- Auto-formatting of some files. [#28516]
- VideoPress: enqueue video block assets by using the Assets class [#28965]
- VideoPress: fix detecting auto-generated issue [#28945]
- VideoPress: tweak poster control styles [#29033]

### Fixed
- VideoPress: Fix dashboard fatal mistake when reading malformed local video [#29011]

## [0.10.11] - 2023-02-15
### Fixed
- VideoPress: Disable local library upload button when video is already uploaded (mobile) [#28958]

## [0.10.10] - 2023-02-15
### Added
- VideoPress: Register block for native [#28812]

### Changed
- Update to React 18. [#28710]
- VideoPress: do not use JS template to build queryString of the chapter file to avoid concat_js=no issues [#28915]

### Fixed
- VideoPress: Fix custom CSS classes removal [#28882]
- VideoPress: Fix image URLs in the block editor [#28852]

## [0.10.9] - 2023-02-08
### Added
- Add allow download option to VideoPress videos in VP dashboard [#28804]
- Add preload toggle to VideoPress block [#28705]
- VideoPress: anticipate privacy state of the video [#28664]
- VideoPress: Enforce chapters restrictions on description parsing [#28731]
- VideoPress: handle VideoPress module connection from video block [#28722]
- VideoPress: re-write token bridge lib [#28659]
- VideoPress: set isPravate attribute based also on private_enabled_for_site [#28769]

### Changed
- Updated package dependencies. [#28682] [#28700]
- VideoPress: do not depend on window.wp.media in getMediaToken() lib [#28660]
- VideoPress: enqueue extensions when registrant plugin is active [#28717]
- VideoPress: improve requesting video data [#28663]

### Fixed
- VideoPress: Fix fatal error when local video cannot be read [#28817]
- VideoPress: Fix token bridge issue in development environment [#28788]

## [0.10.8] - 2023-01-30
### Added
- VideoPress: Add video chapters validation function [#28628]

### Changed
- VideoPress: change how we detect search parameters on the home page to prevent the stuck edit video details page [#28611]
- VideoPress: fix loading state bug on VideoPress video library when the query string parameters are `page=1` [#28627]
- VideoPress: replace the usage of useContext() by local helper function [#28618]

### Fixed
- VideoPress: fix error when uploading tracks in Atomic sites [#28597]

## [0.10.7] - 2023-01-26
### Added
- VideoPress: show Connect banner above video player when the site is not connected [#28585]

### Changed
- Use `flex-end` instead of `end` for better browser compatibility. [#28530]
- VideoPress: change the logic to enqueue video block scripts [#28564]

## [0.10.6] - 2023-01-25
### Changed
- VideoPress: Refactor video data check when populating block attributes [#28566]
- VideoPress: Show site default privacy setting in video block control [#28553]

## [0.10.5] - 2023-01-23
### Added
- VideoPress: add connect banner when user is not connected [#28501]
- VideoPress: do not prompt to convert embed block to VideoPress video block [#28474]
- VideoPress: do not request video data when user is not connected [#28493]
- VideoPress: improve buildVideoPressURL(). Add tests. [#28465]

### Changed
- Block bundling: sunset existing methods in favor of new `JETPACK_BLOCKS_VARIATION` constant [#28390]
- VideoPress: Prevent flash of initial state when there are search params [#28528]
- VideoPress: remove undesired border of the video player [#28484]
- VideoPress: tweak uploader layout of the VideoPress video block [#28482]

### Fixed
- VideoPress: fix replace video by uploading a new file issue [#28451]

## [0.10.4] - 2023-01-18
### Added
- VideoPress: check source language length of the video chapters [#28406]

## [0.10.3] - 2023-01-16
### Added
- VideoPress: add anchor support to VideoPress video block [#28377]
- VideoPress: add rating selector on video details edit page [#28347]

### Changed
- VideoPress: avoid requesting unneeded preview when block mounts [#28311]
- VideoPress: fix exception when deleting last video of page [#28281]
- VideoPress: skip rating checking when pulling video data for the block [#28374]
- VideoPress: tweak the footer of the uploader component [#28337]
- VideoPress: use @wordpress/html-entities to handle html entities [#28376]

### Fixed
- VideoPress: enhance behavior when deleting multiple videos [#28302]
- VideoPress: fix render player once file uploads issue [#28296]
- VideoPress: fix setting title when uploading video file [#28329]
- VideoPress: render properly title and description inputs of the video block [#28341]

## [0.10.2] - 2023-01-11
### Added
- VideoPress: add Cancel button to uploading file component when replacing file [#28188]
- VideoPress: add Replace control to video block [#28162]
- VideoPress: minor TS enhancement in the useSearchParams() hook [#28250]
- VideoPress: re-implemnt useResumableUploader().
  VideoPress: Iterate over resumable file uploader
    * Re implement useResumableUploader() hook with TS
    * Update VideoPress uploader to use this hook
    * Update getMediaToken() to support jwt-upload one
    * Fixes VideoPress: Editor hits the jwt endpoint unneeded #28131
    * Move upload to resumableFileUploader()
    * More TypeScript Changes [#28135]
- VideoPress: re-write VideoPress block with TypeScript [#28229]
- VideoPress: Route search query parameter so search results can be shared. [#28064]
- VideoPress: set block video by providing a GUID value [#28233]
- VideoPress: Support replace the video by setting an URL from the replace control [#28221]

### Changed
- Updated package dependencies. [#28127] [#28128] [#28129] [#28268] [#28278]
- VideoPress: set video URL in the Replace control based on the privacy [#28239]
- VideoPress: Support edit privacy on edit details page [#28240]
- VideoPress: TS enhancements in use Video data hooks [#28143]
- VideoPress: update libs used to upload a video in the dashboard context [#28163]
- VideoPress: Update no video dashboard UI to have one CTA [#28236]

### Removed
- VideoPress: remove video chapters block [#28206]

### Fixed
- VideoPress: Adjust number of placeholders when loading [#28165]
- VideoPress: change the way to detect when the media is a File instance [#28194]
- VideoPress: clean video attributes that are not options when replacing the video file [#28249]
- VideoPress: fix duplicating uploaded file when replacing the video [#28196]
- VideoPress: Fix local video listed as VideoPress video [#28237]

## [0.10.1] - 2023-01-02
### Fixed
- VideoPress: fix plugin presence check and default height. [#28083]

## [0.10.0] - 2022-12-27
### Added
- VideoPress: add core/embed transform from/to video block [#27979]
- VideoPress: Add videopress shortcode [#27842]
- VideoPress: improve blocks building process [#28025]
- VideoPress: show error notice when updating data video fails [#27992]
- VideoPress: sync video `post_id` with block attribute `id` [#27864]

### Changed
- Fix layout visual issues [#28055]
- Updated package dependency. [#28006]
- VideoPress: do not convert core/embed to videopress/video on-the-fly [#27942]

### Removed
- VideoPress: remove video editor.js unused file [#28060]

## [0.9.2] - 2022-12-19
### Changed
- VideoPress: filter the video fields that re-renders the player when changed. [#27862]

## [0.9.1] - 2022-12-19
### Changed
- Updated package dependencies. [#27887, #27888, #27916]
- Update Jetpack VideoPress logo. [#27807]
- VideoPress: set fill property of the VideoPress video icons. [#27865]

### Removed
- Remove src/client files from final bundle. [#27926]

## [0.9.0] - 2022-12-12
### Added
- Ignore .vscode/ folder [#27794]
- VideoPress: Add "Show video sharing menu" control to VideoPress block [#27784]
- VideoPress: Add first video popover [#27714]
- VideoPress: Handle URL pagination for video list/grid so every page has it's own URL. [#27813]

### Changed
- VideoPress: do not prompt to convert core/embed to videopress/video for Simple sites [#27839]

### Fixed
- VideoPress: fix issue when detecting autogenerated video track [#27814]
- VideoPress: fix issue when setting the video block video from the media library [#27799]
- VideoPress: fix removing and uploading video tracks on Simple sites [#27810]
- VideoPress: set v1.1/videos endpoint as global when requesting video data [#27804]

## [0.8.4] - 2022-12-06
### Changed
- Updated package dependencies. [#27340]

### Fixed
- VideoPress: Use the filter state to check/uncheck the checkboxes associated to each filter value. [#27744]

## [0.8.3] - 2022-12-02
### Added
- VideoPress: add debug() tool. Improve in-sync process [#27669]
- VideoPress: handle overwriting video track file [#27633]
- VideoPress: re-render player after a new track uploads [#27713]
- VideoPress: refresh UI when video track deletes [#27646]
- VideoPress: show a static image when the block acts as an example [#27686]
- VideoPress: update tracks list once new track uploads [#27704]
- VideoPress: upload track file to VideoPress server [#27631]

### Changed
- Updated package dependencies. [#27688]
- VideoPress: Disable delete_posts capability for VideoPress attachments if user is disconnected. [#27665]
- VideoPress: do not set icon color at SVG markup level [#27687]
- VideoPress: fix visual issue in Track list component when no tracks [#27648]
- VideoPress: handle properly when adding or replacing new video track [#27716]
- VideoPress: re-implement track control using ToolbarDropdownMenu [#27635]
- VideoPress: refresh video player when deleting track [#27649]
- VideoPress: remove Preload playback control from the video block sidebar [#27701]
- VideoPress: update tracks icon [#27650]

### Removed
- VideoPress: Remove caption field from edit page [#27718]

### Fixed
- Fixes issue where video meta could not be saved on a WP.com simple site. [#27725]
- VideoPress: Fix the thumbnail selection to allow selecting the last frame of the video. [#27638]
- VideoPress: fix video block conversion issue [#27678]

## [0.8.2] - 2022-11-28
### Added
- VideoPress: add example image to the dynamic colors panel [#27599]
- VideoPress: add JITM wrapper [#27579]
- VideoPress: add TrackForm component [#27627]
- VideoPress: check auto-generated chapters file [#27544]
- VideoPress: expose the array of VideoPress settings on the client initial state. [#27596]
- VideoPress: implement tracks control implementation [#27578] [#27595]

### Changed
- Updated package dependencies. [#27575]
- VideoPress: improve inline explanation for block panel options [#27563]
- VideoPress: include videos with Site Default privacy setting on the search results, choosing between the public or private filter based on the site default privacy setting. [#27603]
- VideoPress: use a generic filter message when there are no videos available and a search term is not present. [#27580]

### Fixed
- VideoPress: Fix go back link width [#27602]

## [0.8.1] - 2022-11-22
### Added
- Added VideoPress feedback link to the VideoPress block. [#27450]
- VideoPress: add "Details panel" to v6 [#27428]
- VideoPress: Add "learn how" chapters modal [#27438]
- VideoPress: add block editor dependencies [#27489]
- VideoPress: add dimensions panel to video block [#27520]
- VideoPress: add rating control to Details panel [#27415]
- VideoPress: check $products data before to pick the prices [#27504]
- VideoPress: fix issue when setting video privacy [#27435]
- VideoPress: implement "Allow download" control to v6 [#27420]
- VideoPress: implement Privacy control [#27401]
- VideoPress: improve when re-rendering the video player [#27546]
- VideoPress: register and sync isPrivate block attribute [#27493]
- VideoPress: Sync video tracks data in video block [#27495]
- VideoPress: Updated the list of plans that have VideoPress included. [#27536]

### Changed
- Updated package dependencies. [#26069] [#26736] [#27043]
- VideoPress: exposed the site purchases list on the client initial state, dropping the need of a request to the My Jetpack purchases endpoint. [#27533]
- VideoPress: Remove extra resize circle on block [#27498]
- VideoPress: show pricing based on sale coupons [#27535]
- VideoPress: switch to v1.1/videos when requesting video data [#27488]
- VideoPress: TypeScriptify code [#27419]

### Fixed
- VideoPress: Add backend verification on update routes when user is disconnected [#27455]
- VideoPress: Add Jetpack Complete plan to list of valid purchased plans [#27500]
- VideoPress: Disable actions when user is not connected or there is no connected site owner [#27402]
- VideoPress: fix product plan [#27502]
- VideoPress: Fix video getter function call [#27534]
- VideoPress: Remove storage meter on free plan [#27549]
- VideoPress: Set a static list of allowed video extensions allowed on VideoPress. [#27457]
- VideoPress: Set the playback token on the video URL and the new poster URL when the video needs it. [#27404]

## [0.8.0] - 2022-11-14
### Added
- VideoPress: add Color Panel component [#27381]
- VideoPress: add file drop support after first video [#27297]
- VideoPress: connect UI of settings section with the data handling. [#27350]
- VideoPress: create endpoints to fetch and update the VideoPress settings. [#27293]
- VideoPress: create selector/resolver machinery to fetch VideoPress site privacy setting from the backend. [#27321]
- VideoPress: enable thumbnail selection from video frame on quick action [#27364]
- VideoPress: exposed video_is_private flag on each video, taking into account the video privacy setting as well as the VideoPress site-wide privacy setting. [#27349]
- VideoPress: mitigate video re-rendering flicker [#27305]

### Changed
- Updated package dependencies. [#27289]
- VideoPress: allow keyboard navigation on video quick actions [#27378]
- VideoPress: allow selection of multiple files [#27357]
- VideoPress: introduce PlaybackControl component [#27303]
- VideoPress: remove the fallback video [#27315]
- VideoPress: rename Match video title with Dynamic color [#27385]
- VideoPress: show Settings only when connected [#27361]
- VideoPress: unify file drag and drop UI [#27348]

### Fixed
- VideoPress: fix an issue with private VideoPress videos timing out when script loading is delayed. [#27211]
- VideoPress: change the resolver to rely on the new needsPlaybackToken flag when deciding if a video needs a playback token. [#27380]
- VideoPress: disable automatic re-focus on video quick action popover close [#27338]
- VideoPress: fix bug and return with select thumbnail from frame [#27309]

## [0.7.0] - 2022-11-07
### Added
- Adding the new Video Chapter block. [#27240]
- Videopress: add a notice and a modal informing the users how they can create chapters. [#27244]
- VideoPress: add inspector controls to VideoPress chapters block. [#27242]
- VideoPress: add Site Settings section. [#27290]
- VideoPress: add video chapters style selector component. [#27237]
- VideoPress: add VideoPress video block select control. [#27214]
- VideoPress: introduce initial layout for chapters. [#27246]
- VideoPress: scaffolding Video Chapters block. [#27241]
- VideoPress: show message when there are no search results. [#27275]

### Changed
- Modified the VideoPress block's prompt to add a VideoChapters block so that the button functions as expected. [#27248]
- VideoPress: improve the re-rendering process of the video player when editing video props. [#27192]
- VideoPress: re-organize hooks to keep video data in sync. [#27227]

### Fixed
- VideoPress: change base number to 10 and total space value to 10^12 so we refer to it in terabytes instead of tebibytes, keeping consistency between marketing and product. [#27274]
- VideoPress: fix privacy column icon. [#27277]
- VideoPress: make sure media details are set before using them. [#27262]

## [0.6.5] - 2022-11-01
### Added
- VideoPress: add getMediaToken() async helper [#27180]
- VideoPress: add isBetaExtension() helper [#27179]
- VideoPress: add isExtensionEnabled() helper" [#27156]
- VideoPress: Add upload progress to VideoThumbnail and correct states on VideoRow [#27098]
- VideoPress: expose site-type to the client side [#27191]
- VideoPress: implement extensions (beta) handling [#27133]
- VideoPress: migrate video chapters feature from jetpack to videopress [#27178]

### Changed
- Updated package dependencies. [#27089]
- VideoPress: Change deprecated prop on VideoQuickActions [#27057]
- VideoPress: Change the playback token handling to expire tokens after 24h. [#27136]
- VideoPress: fix width of the actionable placeholder of v6 [#27099]

### Fixed
- VideoPress: Add processing state to video thumbnail on edit page [#27148]
- VideoPress: Allow actions and stats on VideoCard when processing video and fix styles [#27123]
- VideoPress: fix trying to get token when user is disconnected bug [#27067]
- VideoPress: Fix typescript issues [#27066]
- VideoPress: Get video title from backend after upload to avoid dirty form while processing [#27188]

## [0.6.4] - 2022-10-25
### Fixed
- VideoPress: Update polling time when processing [#27056]

## [0.6.3] - 2022-10-25
### Added
- VideoPress: Add component unload prevention on video details edit when there are unsaved changes [#26919]
- VideoPress: add GlobalNotice component [#26973]
- VideoPress: add loading state to connect button righ after user clicks on it [#26958]
- VideoPress: Add support to the use of playback tokens on the details page, so it's possible to see thumbnails on videos that are private. [#26996]
- VideoPress: Expose VideoPress playback token generation endpoint to enable client display of private videos and thumbnails. [#26974]
- VideoPress: give access to secondary admins [#26962]
- VideoPress: handle show admin or pricing based on a local state [#26977]
- VideoPress: handle UI when setting private video in the quick actions component [#27035]
- VideoPress: make tracks works [#27040]
- VideoPress: show an actionable notice when user connection is required [#26986]
- VideoPress: Upload from library [#26948]

### Changed
- Updated package dependencies. [#26705]
- VideoPress: Hide thumbnail actions and open library directly [#27038]
- VideoPress: show video thumbnails for private videos in the list view [#27024]

### Fixed
- VideoPress: Add check for site connectivity on video details edit page [#26969]
- VideoPress: Check for empty poster image on video polling after upload [#27000]
- VideoPress: enqueue token bridge script when `init` action [#27021]
- VideoPress: Fix unsaved changes prompt when updating video thumbnail [#26989]
- VideoPress: Remove ConnectionErrorNotice component on dashboard when there is no connection issue [#26997]

## [0.6.2] - 2022-10-19
### Added
- VideoPress: Add confirmation before leaving page when upload is in progress [#26912]
- VideoPress: Scroll to top on route change [#26915]
- VideoPress: track page view and checking out events [#26894]

### Changed
- Updated package dependencies. [#26883]
- VideoPress: change the videopress redirect value to lead to product page [#26886]

### Fixed
- VideoPress: disable upoading button when site supports paid feature [#26876]
- VideoPress: Fix focus style on ClipboardButtonInput component [#26880]
- VideoPress: fix the issue when uploading the file by dropping it off on the media placeholder [#26907]
- VideoPress: Use allowed video extensions from initial state [#26862]
- VideoPress: Use camera icon as thumbnail when the video is private. [#26898]

## [0.6.1] - 2022-10-17
### Added
- VideoPress: add an actionable dialog when the site needs connect [#26819]
- VideoPress: Allow the use of multiple values on the `videopress_rating` and `videopress_privacy_setting` filters, using comma as the separator for the values. [#26830]
- VideoPress: do not block quick actions when uploading poster image [#26853]
- VideoPress: Expose the list of blog users on the application initial state var [#26857]
- VideoPress: filter videos by Filter Section [#26845]
- VideoPress: filter videos by uploader [#26859]
- VideoPress: Loading mode for VideoRow [#26834]
- VideoPress: Persist library type [#26836]

### Changed
- Updated package dependencies. [#26851]
- VideoPress: minor FilterSection component refactoring [#26837]

### Fixed
- VideoPress: Add thumbnail and loading state when uploading poster image on video row [#26856]
- VideoPress: Extract poster image update to actions with loading meta state [#26833]
- VideoPress: fix bug when site contains local videos [#26843]

## [0.6.0] - 2022-10-13
### Added
- VideoPress: add dialog to convert core/video to videopress/video [#26768]
- VideoPress: Add poster image upload to video quick actions [#26762]
- VideoPress: Add support to `videopress_privacy_setting` and `videopress_rating` query filters to filter media attachments using the respectives meta keys. [#26777]
- VideoPress: connect videos Filter UI with the data handling [#26825]
- VideoPress: expose local videos in the initial state [#26743]
- VideoPress: first pagination approach for Local videos [#26794]
- VideoPress: implement a custom VideoPress video block recovery [#26787]
- VideoPress: reduxify local videos. first approach [#26746]
- VideoPress: reorganize and improve URL helpers [#26740]
- VideoPress: show total videos in the Local videos section [#26789]
- VideoPress: start to handle loading state for local videos [#26797]
- VideoPress: style checkout button when checking out [#26798]
- VideoPress: Surface filtering-relevant VideoPress meta keys, copying it from the attachment `videopress` metadata object to searcheable new meta key. [#26769]

### Changed
- Updated package dependencies. [#26790]
- VideoPress: move v6 core/video transfrom from VideoPress to Jetpack plugin [#26799]
- VideoPress: Pagination and search while uploading [#26780]

### Fixed
- VideoPress: Make sure the thumbnail var is set before using it to prevent "Undefined variable" notice [#26801]
- VideoPress: Thumbnail z-index [#26771]
- VideoPress: Uploading states responsive behavior [#26770]

## [0.5.1] - 2022-10-11
### Added
- VideoPress: Create new videopress/v1/site endpoint to fetch site data regardless of having the Jetpack plugin active on the target site. [#26652]
- VideoPress: handle core/oembed videopress block variation [#26735]
- VideoPress: improve UI when loading video in the frame selector modal [#26684]
- VideoPress: Include a new `no_videopress` query string parameter to remove from the list all VideoPress related media. [#26734]
- VideoPress: Provide the used storage space on the initial state data, using the site information fetched from the WPCOM API. [#26672]
- VideoPress: request site purchases to check VideoPress is supported by the site [#26630]
- VideoPress: switch privacy icon according to video privacy [#26667]

### Changed
- VideoPress: disable privacy button when updating video privacy [#26673]
- VideoPress: hide spinner in frame selector when video is loaded [#26689]
- VideoPress: Move upload data to store [#26627]
- VideoPress: Remove arrows from video quick action popovers [#26724]
- VideorPress: change the dialog message to convert from core/oembed to VideoPress video block [#26744]

### Fixed
- VideoPress: Change the endpoint used by the client to fetch the site information, so we request the storage usage from the new VideoPress-specific endpoint. [#26677]
- VideoPress: check whether the $site_data is a WP_Error instance before to het the storage used data [#26679]
- VideoPress: Fix modal layout with core gutenberg version [#26674]
- VideoPress: Fix uploaded video count update [#26651]
- VideoPress: Load data when user enter directly on edit page [#26631]
- VideoPress: Wrap the request for connection-dependent initial state data around a connection check, so we only set it when there is actually an active connection. [#26685]

## [0.5.0] - 2022-10-05
### Added
- Add the new connection error message to VideoPress. [#26579]
- VideoPress:
    - Request Product data not tied to the site
    - Expose that data to the client
    - Use them to show the price in the UI [#26538]
- VideoPress: Add loading state for dashboard [#26542]
- VideoPress: add PricingSection component [#26514]
- VideoPress: add storage meter to the Admin page [#26475]
- VideoPress: add videos stats endpoint. [#26496]
- VideoPress: connect the user from the Pricing section [#26517]
- VideoPress: do not perform async request to get videos in the first rendering [#26560]
- VideoPress: Loding mode in EditVideoDetails [#26493]
- VideoPress: Provide the list of allowed video extensions on the client initial state, fetching it from the site `get_allowed_mime_types()` list. [#26537]
- VideoPress: register the deleting video state [#26506]
- VideoPress: send initial state to the client [#26548]

### Changed
- Updated package dependencies. [#26457]
- VideoPress: Add quick actions on VideoRow for mobile [#26534]
- VideoPress: Adds the caption as a possible field on the video meta update endpoint and set the attachment post_excerpt and meta fields with it's value. [#26455]
- VideoPress: Fix filters mobile layout on dashboard library [#26518]
- VideoPress: Fix mobile style on dashboard library [#26515]
- VideoPress: Fix video edit header on mobile [#26529]
- VideoPress: Mobile layout for VideoCard component [#26491]
- VideoPress: Move upload-jwt to wpcom/v2 namespace [#26559]
- VideoPress: refresh video list right after a video is removed [#26607]

### Fixed
- Components: fix the positio of TOS component of the PricingTable cmp [#26509]
- VideoPress: Add a check for video url before rendering VideoPress block [#26578]
- VideoPress: Add thumbnail selection on video quick actions [#26612]
- VideoPress: Allows empty caption and description values so it's possible to save empty fields from the frontend. [#26564]
- VideoPress: Allows empty title value so it's possible to save empty fields from the frontend. [#26615]
- VideoPress: fix bug when deleting videos [#26553]
- VideoPress: fix current privavy of the video in the UI [#26591]
- VideoPress: fix Maximum update depth exceeded warning triggered from the useVideoDetails() hook [#26582]
- VideoPress: fix showing product price at the very first rendering [#26586]
- VideoPress: Remove button for adding new video when user cannot upload more videos [#26625]
- VideoPress: restore pagination section [#26576]
- VideoPress: Update video count on videos fetch [#26628]

## [0.4.1] - 2022-09-27
### Added
- VideoPress: add contextual upgrade trigger to dashboard. [#26403]
- VideoPress: add placeholder component. [#26478]
- VideoPress: add poster endpoint. [#26291]
- VideoPress: add sub actions to VideoQuickActions component. [#26378]
- VideoPress: add updateVideoPrivacy() action. [#26380]
- VideoPress: add uploaded video count fetch functions. [#26368]
- VideoPress: add upload jwt endpoint. [#26406]
- VideoPress: be able to remove video from the UI. [#26439]
- VideoPress: expose and store more video data. [#26369]
- VideoPress: included raw video caption on the jetpack_videopress field from the media details endpoint. [#26409]
- VideoPress: link search input load state to videos fetch state on dashboard. [#26382]
- VideoPress: set video privacy from Video Grid / dashboard. [#26405]
- VideoPress: support selecting poster by frame. [#26317]
- VideoPress: upload video from dashboard. [#26461]

### Changed
- Updated package dependencies.
- VideoPress: add file extension filter on file selection. [#26454]
- VideoPress: add VideoUploadArea component for first use screen. [#26333]
- VideoPress: hide pagination when there are less than two pages. [#26383]
- VideoPress: hit wp/v2/media to request videos data. [#26318]
- VideoPress: make Pagination work with trully data. [#26326]
- VideoPress: resolve addVideo() selector. [#26331]

### Fixed
- Set the right mapping for the caption field, relying on the new jetpack_videopress.caption raw information. [#26440]
- Set the right source for the total of videos counter on the VideoPress library page. [#26365]
- StoryBook: fix nonexistent pkg bug. [#26407]
- VideoPress: fix printing the upload video date. [#26332]
- VideoPress: fix SearchInput clear and initial typing behavior on dashboard. [#26363]
- VideoPress: fix updating the store when editing video data. [#26352]

## [0.4.0] - 2022-09-20
### Added
- VideoPress: implement filter section UI in the dashboard [#26169]
- VideoPress: Load real data at Edit Details page [#26211]
- VideoPress: sync video `description` value [#26235]
- VideoPress: update post title and content via the /videopress/meta endpoint [#26256]
- VideoPress: Update title, description and caption at backend [#26240]

### Changed
- Updated package dependencies.
- VideoPress: expose title and description in jetpack_videopress endpoint response body [#26228]
- VideoPress: sanitize the videopress description field like a textarea [#26242]
- VideoPress: Support endAdornment in Input [#26206]

### Removed
- VideoPress: Remove chapter extraction helper function [#26209]

## [0.3.1] - 2022-09-13
### Added
- VideoPress: add onSearch() prop to SearchInput component. [#26128]
- VideoPress: add video chapters extraction helper function. [#26181]
- VideoPress: introduce FilterButton component. [#26155]
- VideoPress: introduce minimal Edit Details page. [#26150]
- VideoPress: moved jetpack_videopress REST custom field to VideoPress package. [#26140]
- VideoPress: search videos when typing on the Search component. [#26139]
- VideoPress: support type, size and label in input. [#26127]

### Changed
- Updated package dependencies. [#26176]
- VideoPress: Extract VideoDetails and VideoThumbnail from VideoCard. [#26148, 26149]
- VideoPress: fix library titles. [#26145]
- VideoPress: fix styles, add loading state and clear icon to input component. [#26158]
- VideoPress: handle how the VideoCard looks when no data is provided. [#26124]

### Fixed
- VideoPress: remove white space in VP Logo. [#26121]

## [0.3.0] - 2022-09-08
### Added
- Added for videopress videos in the media selector [#25969]
- Migrating Media Library UI snippets to pkg [#25877]
- VideoPress: Add Input and SearchInput components [#25966]
- VideoPress: add query object to the getVideos() selector [#26074]
- VideoPress: Add register_videopress_blocks() method to register all VideoPress blocks [#25901]
- VideoPress: add VideoCard component [#25992]
- VideoPress: add VideosGrid component. First approach. [#25996]
- VideoPress: Add VideoStatsGroup component [#25998]
- VideoPress: Add VideoStorageMeter component [#25936]
- VideoPress: Alpha admin page [#25905]
- VideoPress: connect data with the client app [#26073]
- VideoPress: extend the media endpoint with the jetpack_videopress_guid field [#26043]
- VideoPress: first approach of data handling [#26067]
- VideoPress: implement quick actions in the VideoCard component [#26010]
- VideoPress: Introduce VideoList component [#25898]
- VideoPress Block: allow editing of some block settings while uploading. [#24556]

### Changed
- Change VideoPress into a Hybrid product in My Jetpack [#25954]
- Require user connection to upload video [#25962]
- Updated package dependencies.
- VideoPress: Improve feedback for upload/previewing [#25952]
- VideoPress: Introduce VideoQuickActions [#26016]
- VideoPress: iterate over VideoThumbnailEdit component [#25956]
- VideoPress: rename VideosGrid component to VideoGrid [#26008]
- VideoPress: set VideoThumbnail aspect ratio. Improve stories. [#25981]
- VideoPress: split up VideoDetailsCard into two new components [#25895]
- VideoPress: Support enable and disable columns and actions at VideoRow/VideoList [#25968]

### Fixed
- Ensure passed args are integer in TUS File class [#26026]

## [0.2.1] - 2022-08-30
### Added
- Upload from Media Library in the block [#25792]
- VideoPress: Add edit dropdown menu to the VideoDetailsCard component [#25817]
- VideoPress: add Logo component [#25875]
- VideoPress: Add minColumns prop to pagination component [#25876]
- VideoPress: Add Pagination component [#25871]
- VideoPress: Introduce Checkbox component [#25893]
- Videopress: Introduce VideoRow component [#25798]
- VideoPress: minor ClipboardButtonInput story enhancement [#25808]
- VideoPress: Support edit from upload [#25849]
- VideoPress: Wrap app with ThemeProvider [#25869]
- VideoPress pkg: Add VideoDetailsCard component [#25731]
- VideoPress plugin hijacks video attachment edit page [#25732]

### Changed
- Updated package dependencies. [#25694] [#25814]
- VideoPress: Fix dropdown menu position of the VideoDetailsCard component [#25860]
- VideoPress Pkg: apply changes according on the `videopress/video` name convention for the video block [#25844]

### Removed
- VideoPress: Removed isLoading prop from VideoUploadArea component [#25820]

### Fixed
- Avoid conflict with old versions of Jetpack plugin [#25925]
- Fixing initialization and error handling [#25863]
- VideoPress Pkg: Avoiding re-register the VideoPress video [#25841]
- When adding video from local library that was previously uploaded to VideoPress, check if videopress attachment still exists [#25848]

## [0.2.0] - 2022-08-23
### Added
- Add the VideoUploadArea component without functionality [#25432]
- Migrate VideoPress block to pkg [#25387]
- VideoPress: add ClipboardButtonInput component [#25730]
- VideoPress: serve a minified token bridge version in production env [#25683]
- VPBlock: Support edit from upload (V6) [#25392]

### Changed
- Initialize VideoPress admin UI from the package [#25692]
- Updated package dependencies. [#25338, #25339, #25387, #25628, #25692, #25707, #25762, #25764, #25769]
- VideoPress: capital P [#25717]
- VideoPress: move client-source files from plugin to package [#25687]
- VideoPress: move videopress-token-bridge.js to client/ folder in the VideoPress package [#25676]
- VideoPress: remove sideEffect from package.json [#25714]

### Fixed
- Only add the VideoPress bridge script when a VideoPress player will be rendered on the page. [#24985]

## [0.1.5] - 2022-08-16
### Changed
- Migrating VideoPress code from the plugin to the package [#25412]
- Moving videopress dependencies to the package [#25398]
- Updated package dependencies. [#25347] [#25412]

### Fixed
- Fixed missing import for recent VideoPress namespace changes [#25638]

## [0.1.4] - 2022-08-09

- Added REST api endpoint [#25042]

## [0.1.3] - 2022-08-03
### Added
- Added REST api endpoint [#25042]

### Changed
- Updated package dependencies. [#25300, #25315]
- VideoPress: Change package textdomain [#25309]

## [0.1.2] - 2022-07-26
### Changed
- Updated package dependencies. [#25158]

## [0.1.1] - 2022-07-19
### Added
- Add VideoPress Options class [#25047]
- VideoPress: move oEmbed registration to VideoPress package. [#25090]
- XMLRPC class [#24997]

### Changed
- Add mirror repository information to package info. [#25071]
- Updated package dependencies. [#25047]

## 0.1.0 - 2022-07-12
### Added
- Created empty package [#24952]

[0.71.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.70.0...v0.71.0
[0.70.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.69.0...v0.70.0
[0.69.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.68.1...v0.69.0
[0.68.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.68.0...v0.68.1
[0.68.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.67.0...v0.68.0
[0.67.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.66.1...v0.67.0
[0.66.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.66.0...v0.66.1
[0.66.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.65.0...v0.66.0
[0.65.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.64.0...v0.65.0
[0.64.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.63.1...v0.64.0
[0.63.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.63.0...v0.63.1
[0.63.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.62.0...v0.63.0
[0.62.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.61.0...v0.62.0
[0.61.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.60.1...v0.61.0
[0.60.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.60.0...v0.60.1
[0.60.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.59.0...v0.60.0
[0.59.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.58.0...v0.59.0
[0.58.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.57.0...v0.58.0
[0.57.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.56.0...v0.57.0
[0.56.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.55.0...v0.56.0
[0.55.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.54.0...v0.55.0
[0.54.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.53.0...v0.54.0
[0.53.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.52.0...v0.53.0
[0.52.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.51.1...v0.52.0
[0.51.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.51.0...v0.51.1
[0.51.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.50.2...v0.51.0
[0.50.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.50.1...v0.50.2
[0.50.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.50.0...v0.50.1
[0.50.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.49.0...v0.50.0
[0.49.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.48.0...v0.49.0
[0.48.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.47.2...v0.48.0
[0.47.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.47.1...v0.47.2
[0.47.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.47.0...v0.47.1
[0.47.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.46.0...v0.47.0
[0.46.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.45.0...v0.46.0
[0.45.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.44.0...v0.45.0
[0.44.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.43.0...v0.44.0
[0.43.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.42.0...v0.43.0
[0.42.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.41.0...v0.42.0
[0.41.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.40.0...v0.41.0
[0.40.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.39.0...v0.40.0
[0.39.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.38.2...v0.39.0
[0.38.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.38.1...v0.38.2
[0.38.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.38.0...v0.38.1
[0.38.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.37.0...v0.38.0
[0.37.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.13...v0.37.0
[0.36.13]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.12...v0.36.13
[0.36.12]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.11...v0.36.12
[0.36.11]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.10...v0.36.11
[0.36.10]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.9...v0.36.10
[0.36.9]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.8...v0.36.9
[0.36.8]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.7...v0.36.8
[0.36.7]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.6...v0.36.7
[0.36.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.5...v0.36.6
[0.36.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.4...v0.36.5
[0.36.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.3...v0.36.4
[0.36.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.2...v0.36.3
[0.36.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.1...v0.36.2
[0.36.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.36.0...v0.36.1
[0.36.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.35.6...v0.36.0
[0.35.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.35.5...v0.35.6
[0.35.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.35.4...v0.35.5
[0.35.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.35.3...v0.35.4
[0.35.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.35.2...v0.35.3
[0.35.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.35.1...v0.35.2
[0.35.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.35.0...v0.35.1
[0.35.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.34.1...v0.35.0
[0.34.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.34.0...v0.34.1
[0.34.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.33.4...v0.34.0
[0.33.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.33.3...v0.33.4
[0.33.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.33.2...v0.33.3
[0.33.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.33.1...v0.33.2
[0.33.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.33.0...v0.33.1
[0.33.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.19...v0.33.0
[0.32.19]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.18...v0.32.19
[0.32.18]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.17...v0.32.18
[0.32.17]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.16...v0.32.17
[0.32.16]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.15...v0.32.16
[0.32.15]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.14...v0.32.15
[0.32.14]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.13...v0.32.14
[0.32.13]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.12...v0.32.13
[0.32.12]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.11...v0.32.12
[0.32.11]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.10...v0.32.11
[0.32.10]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.9...v0.32.10
[0.32.9]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.8...v0.32.9
[0.32.8]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.7...v0.32.8
[0.32.7]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.6...v0.32.7
[0.32.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.5...v0.32.6
[0.32.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.4...v0.32.5
[0.32.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.3...v0.32.4
[0.32.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.2...v0.32.3
[0.32.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.1...v0.32.2
[0.32.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.32.0...v0.32.1
[0.32.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.31.2...v0.32.0
[0.31.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.31.1...v0.31.2
[0.31.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.31.0...v0.31.1
[0.31.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.30.6...v0.31.0
[0.30.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.30.5...v0.30.6
[0.30.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.30.4...v0.30.5
[0.30.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.30.3...v0.30.4
[0.30.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.30.2...v0.30.3
[0.30.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.30.1...v0.30.2
[0.30.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.30.0...v0.30.1
[0.30.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.29.6...v0.30.0
[0.29.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.29.5...v0.29.6
[0.29.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.29.4...v0.29.5
[0.29.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.29.3...v0.29.4
[0.29.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.29.2...v0.29.3
[0.29.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.29.1...v0.29.2
[0.29.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.29.0...v0.29.1
[0.29.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.28.4...v0.29.0
[0.28.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.28.3...v0.28.4
[0.28.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.28.2...v0.28.3
[0.28.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.28.1...v0.28.2
[0.28.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.28.0...v0.28.1
[0.28.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.27.6...v0.28.0
[0.27.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.27.5...v0.27.6
[0.27.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.27.4...v0.27.5
[0.27.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.27.3...v0.27.4
[0.27.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.27.2...v0.27.3
[0.27.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.27.1...v0.27.2
[0.27.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.27.0...v0.27.1
[0.27.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.26.0...v0.27.0
[0.26.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.25.12...v0.26.0
[0.25.12]: https://github.com/Automattic/jetpack-videopress/compare/v0.25.11...v0.25.12
[0.25.11]: https://github.com/Automattic/jetpack-videopress/compare/v0.25.10...v0.25.11
[0.25.10]: https://github.com/Automattic/jetpack-videopress/compare/v0.25.9...v0.25.10
[0.25.9]: https://github.com/Automattic/jetpack-videopress/compare/v0.25.8...v0.25.9
[0.25.8]: https://github.com/Automattic/jetpack-videopress/compare/v0.25.7...v0.25.8
[0.25.7]: https://github.com/Automattic/jetpack-videopress/compare/v0.25.6...v0.25.7
[0.25.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.25.5...v0.25.6
[0.25.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.25.4...v0.25.5
[0.25.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.25.3...v0.25.4
[0.25.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.25.2...v0.25.3
[0.25.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.25.1...v0.25.2
[0.25.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.25.0...v0.25.1
[0.25.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.17...v0.25.0
[0.24.17]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.16...v0.24.17
[0.24.16]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.15...v0.24.16
[0.24.15]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.14...v0.24.15
[0.24.14]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.13...v0.24.14
[0.24.13]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.12...v0.24.13
[0.24.12]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.11...v0.24.12
[0.24.11]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.10...v0.24.11
[0.24.10]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.9...v0.24.10
[0.24.9]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.8...v0.24.9
[0.24.8]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.7...v0.24.8
[0.24.7]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.6...v0.24.7
[0.24.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.5...v0.24.6
[0.24.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.4...v0.24.5
[0.24.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.3...v0.24.4
[0.24.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.2...v0.24.3
[0.24.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.1...v0.24.2
[0.24.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.24.0...v0.24.1
[0.24.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.31...v0.24.0
[0.23.31]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.30...v0.23.31
[0.23.30]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.29...v0.23.30
[0.23.29]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.28...v0.23.29
[0.23.28]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.27...v0.23.28
[0.23.27]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.26...v0.23.27
[0.23.26]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.25...v0.23.26
[0.23.25]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.24...v0.23.25
[0.23.24]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.23...v0.23.24
[0.23.23]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.22...v0.23.23
[0.23.22]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.21...v0.23.22
[0.23.21]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.20...v0.23.21
[0.23.20]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.19...v0.23.20
[0.23.19]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.18...v0.23.19
[0.23.18]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.17...v0.23.18
[0.23.17]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.16...v0.23.17
[0.23.16]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.15...v0.23.16
[0.23.15]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.14...v0.23.15
[0.23.14]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.13...v0.23.14
[0.23.13]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.12...v0.23.13
[0.23.12]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.11...v0.23.12
[0.23.11]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.10...v0.23.11
[0.23.10]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.9...v0.23.10
[0.23.9]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.8...v0.23.9
[0.23.8]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.7...v0.23.8
[0.23.7]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.6...v0.23.7
[0.23.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.5...v0.23.6
[0.23.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.4...v0.23.5
[0.23.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.3...v0.23.4
[0.23.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.2...v0.23.3
[0.23.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.1...v0.23.2
[0.23.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.23.0...v0.23.1
[0.23.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.22.4...v0.23.0
[0.22.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.22.3...v0.22.4
[0.22.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.22.2...v0.22.3
[0.22.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.22.1...v0.22.2
[0.22.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.22.0...v0.22.1
[0.22.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.21.7...v0.22.0
[0.21.7]: https://github.com/Automattic/jetpack-videopress/compare/v0.21.6...v0.21.7
[0.21.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.21.5...v0.21.6
[0.21.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.21.4...v0.21.5
[0.21.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.21.3...v0.21.4
[0.21.3.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.21.3...v0.21.3.1
[0.21.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.21.2...v0.21.3
[0.21.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.21.1...v0.21.2
[0.21.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.21.0...v0.21.1
[0.21.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.20.2...v0.21.0
[0.20.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.20.1...v0.20.2
[0.20.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.20.0...v0.20.1
[0.20.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.19.3...v0.20.0
[0.19.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.19.2...v0.19.3
[0.19.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.19.1...v0.19.2
[0.19.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.19.0...v0.19.1
[0.19.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.18.0...v0.19.0
[0.18.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.17.6...v0.18.0
[0.17.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.17.5...v0.17.6
[0.17.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.17.4...v0.17.5
[0.17.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.17.3...v0.17.4
[0.17.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.17.2...v0.17.3
[0.17.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.17.1...v0.17.2
[0.17.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.17.0...v0.17.1
[0.17.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.16.0...v0.17.0
[0.16.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.15.3...v0.16.0
[0.15.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.15.2...v0.15.3
[0.15.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.15.1...v0.15.2
[0.15.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.15.0...v0.15.1
[0.15.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.13...v0.15.0
[0.14.13]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.12...v0.14.13
[0.14.12]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.11...v0.14.12
[0.14.11]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.10...v0.14.11
[0.14.10]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.9...v0.14.10
[0.14.9]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.8...v0.14.9
[0.14.8]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.7...v0.14.8
[0.14.7]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.6...v0.14.7
[0.14.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.5...v0.14.6
[0.14.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.4...v0.14.5
[0.14.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.3...v0.14.4
[0.14.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.2...v0.14.3
[0.14.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.1...v0.14.2
[0.14.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.14.0...v0.14.1
[0.14.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.13.10...v0.14.0
[0.13.10]: https://github.com/Automattic/jetpack-videopress/compare/v0.13.9...v0.13.10
[0.13.9]: https://github.com/Automattic/jetpack-videopress/compare/v0.13.8...v0.13.9
[0.13.8]: https://github.com/Automattic/jetpack-videopress/compare/v0.13.7...v0.13.8
[0.13.7]: https://github.com/Automattic/jetpack-videopress/compare/v0.13.6...v0.13.7
[0.13.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.13.5...v0.13.6
[0.13.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.13.4...v0.13.5
[0.13.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.13.3...v0.13.4
[0.13.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.13.2...v0.13.3
[0.13.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.13.1...v0.13.2
[0.13.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.13.0...v0.13.1
[0.13.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.12.1...v0.13.0
[0.12.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.12.0...v0.12.1
[0.12.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.11.0...v0.12.0
[0.11.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.10.12...v0.11.0
[0.10.12]: https://github.com/Automattic/jetpack-videopress/compare/v0.10.11...v0.10.12
[0.10.11]: https://github.com/Automattic/jetpack-videopress/compare/v0.10.10...v0.10.11
[0.10.10]: https://github.com/Automattic/jetpack-videopress/compare/v0.10.9...v0.10.10
[0.10.9]: https://github.com/Automattic/jetpack-videopress/compare/v0.10.8...v0.10.9
[0.10.8]: https://github.com/Automattic/jetpack-videopress/compare/v0.10.7...v0.10.8
[0.10.7]: https://github.com/Automattic/jetpack-videopress/compare/v0.10.6...v0.10.7
[0.10.6]: https://github.com/Automattic/jetpack-videopress/compare/v0.10.5...v0.10.6
[0.10.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.10.4...v0.10.5
[0.10.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.10.3...v0.10.4
[0.10.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.10.2...v0.10.3
[0.10.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.10.1...v0.10.2
[0.10.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.10.0...v0.10.1
[0.10.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.9.2...v0.10.0
[0.9.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.9.1...v0.9.2
[0.9.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.9.0...v0.9.1
[0.9.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.8.4...v0.9.0
[0.8.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.8.3...v0.8.4
[0.8.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.8.2...v0.8.3
[0.8.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.8.1...v0.8.2
[0.8.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.8.0...v0.8.1
[0.8.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.6.5...v0.7.0
[0.6.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.6.4...v0.6.5
[0.6.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.6.3...v0.6.4
[0.6.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.6.2...v0.6.3
[0.6.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.6.1...v0.6.2
[0.6.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.6.0...v0.6.1
[0.6.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.5.1...v0.6.0
[0.5.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.4.1...v0.5.0
[0.4.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.3.1...v0.4.0
[0.3.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/Automattic/jetpack-videopress/compare/v0.1.5...v0.2.0
[0.1.5]: https://github.com/Automattic/jetpack-videopress/compare/v0.1.4...v0.1.5
[0.1.4]: https://github.com/Automattic/jetpack-videopress/compare/v0.1.3...v0.1.4
[0.1.3]: https://github.com/Automattic/jetpack-videopress/compare/v0.1.2...v0.1.3
[0.1.2]: https://github.com/Automattic/jetpack-videopress/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/Automattic/jetpack-videopress/compare/v0.1.0...v0.1.1
