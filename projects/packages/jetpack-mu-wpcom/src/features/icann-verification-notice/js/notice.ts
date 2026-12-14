import { wpcomTrackEvent } from '../../../common/tracks';
import { trackOncePerSession } from '../../expiry-notices/js/notice.ts';

document.querySelectorAll< HTMLElement >( '[data-wpcom-icann-notice]' ).forEach( notice => {
	trackOncePerSession(
		`wpcom_icann_notice_${ notice.dataset.wpcomIcannNotice }_impression_fired`,
		'jetpack_icann_verification_notice_impression',
		{}
	);

	notice.querySelectorAll< HTMLAnchorElement >( '[data-wpcom-icann-cta]' ).forEach( link =>
		link.addEventListener( 'click', () =>
			wpcomTrackEvent( 'jetpack_icann_verification_notice_cta_click', {
				cta: link.dataset.wpcomIcannCta ?? 'primary',
			} )
		)
	);
} );
