/**
 * The purchase page's heading, for screen readers only.
 *
 * Jetpack's admin shell takes its progress bar down once the page has an h1 with text, shown or not.
 * Keep it outside AdminPage, or the shell shows this page's header while My Jetpack next loads.
 *
 * @param {object} props      - Component props.
 * @param {string} props.name - Product or bundle name.
 * @return {object} The heading.
 */
export default function InterstitialHeading( { name } ) {
	return <h1 className="screen-reader-text">{ name }</h1>;
}
