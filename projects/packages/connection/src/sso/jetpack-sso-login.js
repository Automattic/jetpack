document.addEventListener( 'DOMContentLoaded', () => {
	const ssoWrap = document.getElementById( 'jetpack-sso-wrap' ),
		loginForm = document.getElementById( 'loginform' );

	// Other plugins reuse #loginform for their own steps (e.g. Two-Factor); leave those forms alone.
	if ( ! loginForm || ! ssoWrap ) {
		return;
	}

	const body = document.querySelector( 'body' ),
		toggleSSO = document.querySelector( '.jetpack-sso-toggle' ),
		overflow = document.createElement( 'div' );

	overflow.className = 'jetpack-sso-clear';

	loginForm.appendChild( overflow );
	overflow.appendChild( document.querySelector( 'p.forgetmenot' ) );
	overflow.appendChild( document.querySelector( 'p.submit' ) );

	loginForm.appendChild( ssoWrap );
	body.classList.add( 'jetpack-sso-repositioned' );

	// The toggle is not rendered when the login form is hidden.
	if ( ! toggleSSO ) {
		return;
	}

	const userLogin = document.getElementById( 'user_login' ),
		userPassword = document.getElementById( 'user_pass' );

	toggleSSO.addEventListener( 'click', e => {
		e.preventDefault();
		body.classList.toggle( 'jetpack-sso-form-display' );
		if ( ! body.classList.contains( 'jetpack-sso-form-display' ) ) {
			userLogin.focus();
			userPassword.disabled = false;
		}
	} );
} );
