/**
 * The purchase page's heading, for screen readers only.
 *
 * Jetpack's admin shell keeps its loading bar up until the page shows an h1. Keep it outside
 * AdminPage: the shell saves the header around the first h1 and shows it on My Jetpack's next load.
 *
 * @param {object} props      - Component props.
 * @param {string} props.name - Product or bundle name.
 * @return {object} The heading.
 */
export default function InterstitialHeading( { name } ) {
	return <h1 className="screen-reader-text">{ name }</h1>;
}
