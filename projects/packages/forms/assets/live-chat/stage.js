// Jetpack Forms wp-build route. WordPress owns React and the admin shell.
export function stage() {
	const { createElement: h, useEffect, useRef, useState } = wp.element;
	const { Button, ToggleControl } = wp.components;
	const { __ } = wp.i18n;
	const mount = useRef(null);
	const api = useRef(null);
	const [enabled, setEnabled] = useState(null);
	useEffect(() => {
		api.current = window.jlcMount(mount.current, setEnabled);
		return () => api.current.destroy();
	}, []);
	return h(
		'section',
		{ className: 'jlc-stage' },
		h(
			'header',
			null,
			h('h1', null, __( 'Live Chat', 'jetpack-forms' )),
			h(
				Button,
				{ href: 'admin.php?page=jetpack-forms-responses-wp-admin', variant: 'link' },
				__( 'Form responses', 'jetpack-forms' )
			),
			enabled !== null &&
				h(ToggleControl, {
					label: enabled ? __( 'Chat enabled', 'jetpack-forms' ) : __( 'Enable chat', 'jetpack-forms' ),
					checked: enabled,
					__nextHasNoMarginBottom: true,
					onChange: (next) => api.current.toggle(next),
				})
		),
		h('div', { ref: mount, className: 'jlc jlc-admin' })
	);
}
