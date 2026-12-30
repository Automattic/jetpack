/**
 * Whether the site currently has VideoPress access, from the inlined boot state.
 *
 * `false` means the plan no longer includes VideoPress (for example after a
 * downgrade), so videos uploaded on a higher plan are shown as private.
 * `undefined` means the value is unknown, so callers must not treat it as a
 * downgrade.
 *
 * @return true or false when the boot state reports access, otherwise undefined.
 */
export function getVideoPressPlanAccess(): boolean | undefined {
	const access =
		typeof JPVIDEOPRESS_INITIAL_STATE !== 'undefined'
			? JPVIDEOPRESS_INITIAL_STATE?.siteData?.hasVideoPressAccess
			: undefined;

	return typeof access === 'boolean' ? access : undefined;
}
