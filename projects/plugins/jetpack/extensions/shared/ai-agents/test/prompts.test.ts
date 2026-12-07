import { buildAgentPrompt } from '../prompts';
import type { AgentTask } from '../types';

const context = { siteName: 'example.com/blog', postId: 42, postTitle: 'A slow weekend' };

describe( 'buildAgentPrompt', () => {
	it.each< [ AgentTask, string ] >( [
		[ 'title', 'post title' ],
		[ 'featured-image', 'featured image' ],
		[ 'excerpt', 'post excerpt' ],
		[ 'feedback', 'Do not change the post' ],
		[ 'seo-title', 'jetpack_seo_html_title' ],
		[ 'seo-description', 'advanced_seo_description' ],
		[ 'alt-text', 'alt text' ],
	] )( 'names the site, the post and where to save for %s', ( task, saveTarget ) => {
		const prompt = buildAgentPrompt( [ task ], context );

		expect( prompt ).toContain( 'example.com/blog' );
		expect( prompt ).toContain( 'ID 42' );
		expect( prompt ).toContain( 'A slow weekend' );
		expect( prompt ).toContain( saveTarget );
	} );

	it( 'covers only the chosen tasks in one prompt', () => {
		const prompt = buildAgentPrompt( [ 'seo-title', 'alt-text' ], context );

		expect( prompt ).toContain( '1. Write an SEO title' );
		expect( prompt ).toContain( '2. Write alt text' );
		expect( prompt ).not.toContain( 'SEO description' );
	} );

	it( 'leaves the connector out for the WordPress Agent', () => {
		expect( buildAgentPrompt( [ 'excerpt' ], context ) ).toContain( 'WordPress.com connector' );
		expect( buildAgentPrompt( [ 'excerpt' ], context, { useConnector: false } ) ).not.toContain(
			'connector'
		);
	} );

	it( 'still identifies an untitled post by its ID', () => {
		const prompt = buildAgentPrompt( [ 'title' ], { ...context, postTitle: ' ' } );

		expect( prompt ).toContain( 'ID 42' );
		expect( prompt ).not.toContain( 'titled' );
	} );
} );
