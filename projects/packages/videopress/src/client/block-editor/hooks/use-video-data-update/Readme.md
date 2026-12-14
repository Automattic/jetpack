# useMediaDataUpdate

React custom hook to update the video data.
It returns a handler (a Promise) to hit the API endpoint.
When a `guid` is given, the server rejects the update unless the media item has that guid.

```jsx
import { useMediaDataUpdate } from './use-video-data-update';

function VideoItem( { id, guid } ) {
	const updateMediaHandler = useMediaDataUpdate( id, guid );

	return (
		<TextControl
			label="title"
			value={ title }
			onChange={ newTitle => updateMediaHandler( { title: newTitle } ) }
		/>
	);
}
```
