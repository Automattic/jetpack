# useAnalytics

React hook that provides access to the functions exported by @automattic/jetpack-analytics by almost autoinitializing it. 
Depends on the connection package @automattic/jetpack-connection


Every event gets these default properties, which a caller can override: `version`, `is_site_connected`, `is_user_connected`, `referring_plugins`, `plan` (the site's plan product slug, such as `personal-bundle`), `site_type` (`simple`, `atomic` or `self-hosted`), `is_a11n` (an Automattician, or a request through the a8c proxy) and `is_test` (a staging, local, non-production or Jurassic Ninja site). The connection properties are read when the event fires, so they stay current if the connection changes after the component mounts.

```es6
import useAnalytics from './hooks/use-analyticis';

function PlansSection() {
	const analytics = useAnalytics();
	const doit = () => {
		analytics.tracks.recordEvent( 'jetpack_doit_click' );
		alert( 'do something' );
	}
	return (
		<div>
			<Button onClick={ doit }>Do it!</Button>
		</div>
	)
}
```
