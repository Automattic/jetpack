# Activity Log

## UI primitives

Follow the `wp-package-ui` and `wp-package-theme` skills in `.agents/skills/` for choosing
components and design tokens. Specific to this package:

- `@wordpress/dataviews` is the backbone here. Extend it through its sub-components
  (`DataViews.Search`, `DataViews.FiltersToggle`, `DataViews.Layout`, `DataViews.Footer`)
  before reaching for lower-level primitives.
- Page layout comes from `AdminPage` in `@automattic/jetpack-components`, which wraps
  `@wordpress/admin-ui`'s `Page`.
