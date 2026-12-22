// Imported first by each test, since the config is read once when the dashboard modules load.
window.jetpackBlazeDashboardConfig = {
	menu_slug: 'advertising',
	initial_state: { currentUser: { user: { localeSlug: 'pt-pt-ao90' } } },
};
window.history.replaceState( null, '', '/wp-admin/admin.php?page=advertising' );
