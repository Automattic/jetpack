# useProductCheckoutWorkflow

Custom hook that performs the needed steps to concrete the checkout workflow.
For this, it'll try to regiter the site in case it's disconnected, and then it'll redirect to the Calypso checkout page.
The hook delegates the task to connect the user when it's disconnected, adding a `unlinked=1` to the checkout URL.

## API

### Arguments
The hook expects a `props` object argument with the following specs:

#### productSlug
this is the WordPress.com product slug.
#### redirectUrl
The URL to redirect to after checkout.
For instance, for security bundle it's usually defined with `jetpack_security_t1_yearly`.
#### siteSuffix (optional)
Site slug suffix to be used as part of Calypso URLs. As default, tt's defined by the [get_site_suffix()](../../../../packages/status/src/class-status.php#L327) backend helper.
#### checkoutBackUrl (optional)
Where checkout's Back button goes, usually the admin screen that started checkout. Checkout follows it when it is on the site's own host or on a Jetpack or Akismet host that Calypso allows. Checkout ignores it on siteless checkout (`checkout/jetpack/…`), which the hook uses when `connectAfterCheckout` is set and the site or user is not connected. Without one, checkout picks a page itself, such as Jetpack's pricing page. Pass an absolute URL: if checkout rejects it, checkout picks no page in its place.
#### siteProductAvailabilityHandler (optional)
A function that resolves `true` when the site already has the product, which skips checkout and connects the user instead. If it rejects or throws, the hook doesn't guess: it neither connects nor redirects, and reports the failure as `checkoutError` so the user can retry.

And it returns also an object with the following keys:

#### checkoutError
The message of the last failure (site registration or product lookup), or `null`. `run` clears it, and `hasCheckoutStarted` goes back to `false` on failure.

#### run
helper function to run the checkout process. Usually, you'd like to asign this function as to an event callback.

```jsx
import { useProductCheckoutWorkflow } from '@automattic/jetpack-connection';

function MyComponent() {
	const { run } = useProductCheckoutWorkflow( {
		productSlug: 'jetpack_security_t1_yearly',
		siteSuffix: 'poweredsite.wordpress.com'
		redirectUrl: 'https://poweredsite.wordpress.com/wp-admin/admin.php?page=jetpack-protect',
	} );

	return (
		<Button onClick={ run }>Add Security plan!</Button>
	)
}
```

#### isRegisterd
determine if the site is registered, or not. It's shortcut to the [getSiteIsRegistering](../../state/selectors.jsx#L10) selector.

#### hasCheckoutStarted*
True right after the checkout process starts. Take advantage of this prop to deal with the delay that happens when the browser starts to redirect to the checkout page.

```jsx
import { useProductCheckoutWorkflow } from '@automattic/jetpack-connection';

function MyComponent() {
	const { run, hasCheckoutStarted } = useProductCheckoutWorkflow( { ... } );

	if ( hasCheckoutStarted ) {
		return <div>Going to checkout page.</div>;
	}

	return (
		<Button onClick={ run }>Add Security plan!</Button>
	)
}
```
