import ConnectionControl from './connection-control';
import { isHeaderControlsEnabled } from './slot';
import type { FC, ReactNode } from 'react';

interface HeaderControlsProps {
	/**
	 * The host page, sent as `context` on the controls' Tracks events. Required so every host names
	 * itself; undefined only when an older host's slot carries none, and is then sent as null.
	 */
	trackingContext: string | undefined;
	/** Replaces the in-place refresh after an unlink, for a dashboard whose own state does not follow the store. */
	onUnlinked?: () => void;
}

/**
 * The shared header's global controls.
 *
 * @param props                 - Component props.
 * @param props.trackingContext - The host page, for Tracks.
 * @param props.onUnlinked      - Called after an unlink instead of refreshing My Jetpack's queries.
 * @return The controls.
 */
const HeaderControls: FC< HeaderControlsProps > = ( { trackingContext, onUnlinked } ) => (
	<ConnectionControl trackingContext={ trackingContext } onUnlinked={ onUnlinked } />
);

/**
 * The value for `AdminPage`'s `globalControls` on My Jetpack's own page: null while the `my-jetpack-header-controls` flag is off.
 *
 * @return The controls, or null.
 */
export const getHeaderControls = (): ReactNode =>
	isHeaderControlsEnabled() ? <HeaderControls trackingContext="my-jetpack" /> : null;

export default HeaderControls;
