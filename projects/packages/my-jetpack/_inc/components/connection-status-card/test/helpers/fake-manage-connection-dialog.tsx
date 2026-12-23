interface FakeManageConnectionDialogProps {
	isOpen: boolean;
	onClose: () => void;
	onUnlinked: () => void;
	onDisconnected?: () => void;
}

/**
 * Stands in for ManageConnectionDialog in host tests, with buttons to close it, finish an unlink or a site disconnect.
 *
 * @param props                - Component props.
 * @param props.isOpen         - Whether the dialog shows.
 * @param props.onClose        - Called by "Close dialog", and first by "Unlink".
 * @param props.onUnlinked     - Called by "Unlink".
 * @param props.onDisconnected - Called by "Disconnect site".
 * @return The fake dialog.
 */
export function FakeManageConnectionDialog( {
	isOpen,
	onClose,
	onUnlinked,
	onDisconnected,
}: FakeManageConnectionDialogProps ) {
	if ( ! isOpen ) {
		return null;
	}

	// The real dialog closes before reporting the unlink.
	const unlink = () => {
		onClose();
		onUnlinked();
	};

	return (
		<>
			<button type="button" onClick={ onClose }>
				Close dialog
			</button>
			{ /* eslint-disable-next-line react/jsx-no-bind */ }
			<button type="button" onClick={ unlink }>
				Unlink
			</button>
			<button type="button" onClick={ onDisconnected }>
				Disconnect site
			</button>
		</>
	);
}
