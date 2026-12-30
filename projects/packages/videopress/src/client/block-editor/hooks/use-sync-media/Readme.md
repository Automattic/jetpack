# useSyncMedia

React custom hook to keep block attributes in sync with the video data.
The hook loads the video data into the block attributes,
and updates the video data with the block's edits after the post saves.
It sends only values entered through the `setAttributesToSync` it returns,
and only once the video data for the block's current guid has loaded
and the site has confirmed it owns the video.

```jsx
import { useSyncMedia } from './use-sync-media';

export default function VideoItemComponent( { attributes, setAttributes } ) {
	const { setAttributesToSync } = useSyncMedia( attributes, setAttributes );

	return (
		<TextControl
			label="title"
			value={ attributes.title }
			onChange={ newTitle => setAttributesToSync( { title: newTitle } ) }
		/>
	);
}
```
