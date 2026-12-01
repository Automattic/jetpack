# Single-report pages

How a plugin adds a page about one entity to the Premium Analytics dashboard: a post, a product, a video.

The page lives at `/report/{path}/{id}`. It shows a header that identifies the entity and a grid of widgets scoped to it. A plugin registers the page from PHP, and the dashboard serves the route, draws the header and renders the grid.

Widget types have their own page, [Dashboard widget types](dashboard-widgets.md).

## Register a page

Hook `jetpack_premium_analytics_register_single_report_pages` and call `register_single_report_page()`:

```php
use const Automattic\Jetpack\PremiumAnalytics\DASHBOARD_NAME;
use function Automattic\Jetpack\PremiumAnalytics\get_dashboard_default_widget_instance;
use function Automattic\Jetpack\PremiumAnalytics\register_single_report_page;

add_action(
	'jetpack_premium_analytics_register_single_report_pages',
	static function () {
		register_single_report_page(
			DASHBOARD_NAME,
			'my-plugin/book',
			array(
				'entity'            => array(
					'kind' => 'postType',
					'name' => 'book',
				),
				'dashboard_section' => 'traffic',
				'default_layout'    => array(
					get_dashboard_default_widget_instance( 'book-sales', 'my-plugin/book-sales', 10, 'full', 2 ),
				),
			)
		);
	},
	20
);
```

`/report/book/42` now opens the report of book 42. The path and the label come from the post type: `book` and its singular name.

The action fires once, when the dashboard first reads its pages, and only where the page API is loaded: the callback needs no `function_exists()` guard.

An id and a path belong to one page each: `register_single_report_page()` returns `false` for a second one. The dashboard's own pages use `post`, `page` and `author`, and VideoPress uses `video`.

Compare `WIDGET_API_VERSION` before registering, as a widget registrant does (see [Version](dashboard-widgets.md#version)). Single-report pages exist since 2.2.0.

## The record

| Argument            | Default                                               | What it does                                                                                          |
| ------------------- | ----------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| `entity`            | None                                                  | The core-data entity the page is about, as `kind` and `name`. Gives the page its header.              |
| `path`              | The post type's name, else the name part of the id    | The `{path}` of the URL: lowercase letters, numbers and hyphens.                                      |
| `label`             | The post type's singular name, else the id            | The kind of entity. Titles the page when the entity has no title.                                     |
| `dashboard_section` | None                                                  | Slug of the dashboard tab the page belongs to. A reader who cannot open the tab cannot open the page. |
| `default_layout`    | Empty                                                 | The widget instances of the page, or a callable returning them.                                       |
| `sections`          | None                                                  | Inner tabs, each with its own layout. See [Inner tabs](#inner-tabs).                                  |
| `scope_param`       | `post_id`                                             | The report param that carries the id to the widgets.                                                  |
| `id_pattern`        | `^[1-9]\d*$`                                          | The regex an id must match, without delimiters.                                                       |
| `icon`              | The Jetpack icon                                      | A registered icon name, such as `jpa/video`. Stands in for the header image.                          |
| `controls`          | A date range control                                  | `false` for a page without controls.                                                                  |
| `is_available`      | The reader can view Stats, and a post type is in REST | A boolean, or a callable that receives the page.                                                      |
| `feature`           | None                                                  | A Stats feature the site's plan may lock.                                                             |
| `reports_page`      | `posts` for a post type, else none                    | The reports page the not-found notice links back to.                                                  |
| `preferences_scope` | `jetpack-premium-analytics/{path}-detail`             | Where the reader's arrangement of the page is stored.                                                 |

Unknown arguments are ignored.

## The header

A page that names an `entity` gets its header from that entity's REST record. The dashboard reads it through core-data, in the `view` context, and takes four properties. Each one is optional.

| Header                         | Record property                    | Without it         |
| ------------------------------ | ---------------------------------- | ------------------ |
| Title                          | `title.rendered`, or `name`        | The page's `label` |
| Image                          | `featured_media`, an attachment id | The page's `icon`  |
| "{label} published on {date}." | `date`                             | No sentence        |
| **View** button                | `link`                             | No button          |

`date` is also where the All time range starts.

An entity whose record lacks a property exposes it under that name:

```php
add_action(
	'rest_api_init',
	static function () {
		register_rest_field(
			'book',
			'featured_media',
			array(
				'get_callback' => static function ( $book ) {
					return (int) get_post_meta( $book['id'], 'cover_image_id', true );
				},
				'schema'       => array( 'type' => 'integer' ),
			)
		);
	}
);
```

core-data knows the post types and the taxonomies registered in REST, and its own entities, such as `root/user`.

A record that is missing, or that the reader may not read, shows a not-found notice. Any other failure offers a retry.

A page without `entity` shows its `label` and its `icon` as the header.

## The widgets

`default_layout` lists widget instances as a dashboard section does: registered widget types, placed with `get_dashboard_default_widget_instance()` (see [Default layouts](dashboard-sections.md#default-layouts)).

Every widget on the page receives the id of the entity in its report params, under `scope_param`. Inside `WidgetRoot`:

```tsx
import { useWidgetRootContext } from '@automattic/jetpack-premium-analytics-sdk';

const { reportParams } = useWidgetRootContext();
const bookId = Number( reportParams?.post_id );
```

The reader can rearrange the page, as they can a dashboard tab.

Another plugin adds an instance to a page through the `jetpack_premium_analytics_single_report_page_default_layout` filter, which receives the layout, the page id, the section slug and the page. An instance of a widget type that is not registered is dropped.

### Inner tabs

`sections` splits the page into tabs. It replaces `default_layout`:

```php
'sections' => array(
	array(
		'slug'           => 'sales',
		'label'          => __( 'Sales', 'my-plugin' ),
		'default_layout' => 'my_plugin_book_sales_layout',
	),
	array(
		'slug'           => 'reviews',
		'label'          => __( 'Reviews', 'my-plugin' ),
		'default_layout' => 'my_plugin_book_reviews_layout',
		'controls'       => false,
	),
),
```

The URL names the open tab in `?section=`. A tab without `controls` takes the page's.

## Link to the page

A `Leaderboard` row opens the page of its post type when its action names the type:

```ts
{
	id: String( book.id ),
	label: book.title,
	value: book.sales,
	action: { kind: 'postLink', id: book.id, postType: 'book', href: book.link },
}
```

From PHP, `Analytics::dashboard_url( '/report/book/42' )` builds the address.

## How it works

![A plugin registers a page on the registration action; the registry keeps it, the pages available to the reader are serialized as records, and the dashboard page carries them inline in its script data, where the report route finds the record by its path.](diagrams/single-report-pages-to-client.svg)

The registry keeps every registered page. The dashboard page carries the ones available to the reader in its script data, and `GET /wpcom/v2/dashboards/{name}/single-report-pages` answers the same records.

![Opening /report/book/42: the route guard finds the record with path book in the script data, checks the id and writes it into the URL; the header is drawn from the entity's REST record, and every widget of the layout receives the id in its report params and requests its own data.](diagrams/single-report-pages-request.svg)

One route serves every page. Its guard finds the record by `path`, checks the id against `id_pattern` and writes it into the URL under `scope_param`, which is where the widgets read it.

## A real consumer

VideoPress registers `/report/video/{id}` in `Analytics_Dashboard::register_single_report_pages()` (`projects/packages/videopress/src/class-analytics-dashboard.php`), and its player widget reads the id in `projects/packages/videopress/widgets/video-player/render.tsx`.

The package registers its own pages in `src/default-single-report-pages.php`.
