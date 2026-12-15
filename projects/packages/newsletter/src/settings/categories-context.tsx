import { createContext, useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { fetchCategories, type Category } from './api';
import type { ReactNode } from 'react';

type CategoriesContextValue = {
	categories: Category[] | null;
	error: string | null;
	loadCategories: () => void;
	appendCategory: ( category: Category ) => void;
};

export const CategoriesContext = createContext< CategoriesContextValue >( {
	categories: null,
	error: null,
	loadCategories: () => undefined,
	appendCategory: () => undefined,
} );

export const CategoriesProvider = ( { children }: { children: ReactNode } ) => {
	const [ categories, setCategories ] = useState< Category[] | null >( null );
	const [ error, setError ] = useState< string | null >( null );

	const loadCategories = useCallback( () => {
		setError( null );
		fetchCategories()
			.then( setCategories )
			.catch( ( err: Error ) =>
				setError( err.message || __( 'Failed to load categories', 'jetpack-newsletter' ) )
			);
	}, [] );

	useEffect( loadCategories, [ loadCategories ] );

	const appendCategory = useCallback( ( category: Category ) => {
		setCategories( current =>
			! current || current.some( cat => cat.id === category.id )
				? current
				: [ ...current, category ]
		);
	}, [] );

	const value = useMemo(
		() => ( { categories, error, loadCategories, appendCategory } ),
		[ categories, error, loadCategories, appendCategory ]
	);
	return <CategoriesContext.Provider value={ value }>{ children }</CategoriesContext.Provider>;
};
