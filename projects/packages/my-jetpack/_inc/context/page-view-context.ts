import { createContext } from 'react';

/**
 * Whether the current view's `jetpack_myjetpack_page_view` is recorded. Product cards wait for it, as
 * reports match each card load to the page view before it. True outside the My Jetpack screen.
 */
export const PageViewContext = createContext( true );
