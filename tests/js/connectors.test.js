/**
 * Tests for the Azure AI Foundry connector module.
 */
import { __experimentalRegisterConnector as mockRegisterConnector } from '@wordpress/connectors';
import { render, act, fireEvent, waitFor } from '@testing-library/react';

const el = window.wp.element.createElement;

let registeredConfig;

describe( 'Azure AI Foundry Connector', () => {
	beforeAll( async () => {
		window.wp.apiFetch.mockResolvedValue( {} );
		await import( '../../src/js/connectors.js' );
		registeredConfig = mockRegisterConnector.mock.calls[ 0 ][ 1 ];
	} );

	beforeEach( () => {
		window.wp.apiFetch.mockReset();
		window.wp.apiFetch.mockResolvedValue( {} );
	} );

	it( 'should register with the expected slug', () => {
		expect( mockRegisterConnector ).toHaveBeenCalled();
		expect( mockRegisterConnector.mock.calls[ 0 ][ 0 ] ).toBe(
			'ai_provider/azure-ai-foundry'
		);
	} );

	it( 'should have the correct name', () => {
		expect( registeredConfig.name ).toBe( 'Azure AI Foundry' );
	} );

	it( 'should have a render function', () => {
		expect( typeof registeredConfig.render ).toBe( 'function' );
	} );

	it( 'should render without errors', async () => {
		window.wp.apiFetch.mockResolvedValue( {
			connectors_ai_azure_ai_foundry_api_key: '',
			connectors_ai_azure_ai_foundry_endpoint: '',
			connectors_ai_azure_ai_foundry_model_name: '',
			connectors_ai_azure_ai_foundry_capabilities: [],
		} );

		const Component = registeredConfig.render;

		let container;
		await act( async () => {
			const result = render(
				el( Component, {
					slug: 'ai_provider/azure-ai-foundry',
					name: 'Azure AI Foundry',
					description: 'Test description',
				} )
			);
			container = result.container;
		} );

		expect( container ).toBeTruthy();
	} );

	it( 'should show Set Up button when not connected', async () => {
		window.wp.apiFetch.mockResolvedValue( {
			connectors_ai_azure_ai_foundry_api_key: '',
			connectors_ai_azure_ai_foundry_endpoint: '',
			connectors_ai_azure_ai_foundry_model_name: '',
			connectors_ai_azure_ai_foundry_capabilities: [],
		} );

		const Component = registeredConfig.render;

		let container;
		await act( async () => {
			const result = render(
				el( Component, {
					slug: 'ai_provider/azure-ai-foundry',
					name: 'Azure AI Foundry',
					description: 'Test',
				} )
			);
			container = result.container;
		} );

		const button = container.querySelector( 'button' );
		expect( button ).toBeTruthy();
		expect( button.textContent ).toBe( 'Set Up' );
	} );

	it( 'should show Edit button when connected', async () => {
		window.wp.apiFetch.mockResolvedValue( {
			connectors_ai_azure_ai_foundry_api_key: '••••••••••••abcd',
			connectors_ai_azure_ai_foundry_endpoint:
				'https://test.services.ai.azure.com',
			connectors_ai_azure_ai_foundry_model_name: 'gpt-4o',
			connectors_ai_azure_ai_foundry_capabilities: [ 'text_generation', 'chat_history' ],
		} );

		const Component = registeredConfig.render;

		let container;
		await act( async () => {
			const result = render(
				el( Component, {
					slug: 'ai_provider/azure-ai-foundry',
					name: 'Azure AI Foundry',
					description: 'Test',
				} )
			);
			container = result.container;
		} );

		const button = container.querySelector( 'button' );
		expect( button ).toBeTruthy();
		expect( button.textContent ).toBe( 'Edit' );
	} );

	it( 'should save API key and endpoint when connecting', async () => {
		window.wp.apiFetch
			.mockResolvedValueOnce( {
				connectors_ai_azure_ai_foundry_api_key: '',
				connectors_ai_azure_ai_foundry_endpoint: '',
				connectors_ai_azure_ai_foundry_model_name: '',
				connectors_ai_azure_ai_foundry_capabilities: [],
			} )
			.mockResolvedValueOnce( {
				connectors_ai_azure_ai_foundry_api_key: '••••••••••••abcd',
			} )
			.mockResolvedValueOnce( {
				connectors_ai_azure_ai_foundry_endpoint: 'https://test.services.ai.azure.com',
			} )
			.mockResolvedValueOnce( {
				model_name: 'gpt-4.1',
				capabilities: [ 'text_generation', 'chat_history' ],
			} );

		const Component = registeredConfig.render;

		let container;
		await act( async () => {
			const result = render(
				el( Component, {
					slug: 'ai_provider/azure-ai-foundry',
					name: 'Azure AI Foundry',
					description: 'Test',
				} )
			);
			container = result.container;
		} );

		const buttons = container.querySelectorAll( 'button' );
		await act( async () => {
			fireEvent.click( buttons[ 0 ] );
		} );

		const inputs = container.querySelectorAll( 'input' );
		await act( async () => {
			fireEvent.change( inputs[ 0 ], { target: { value: 'test-api-key-abcd' } } );
			fireEvent.change( inputs[ 1 ], { target: { value: 'https://test.services.ai.azure.com' } } );
		} );

		const connectButton = Array.from( container.querySelectorAll( 'button' ) ).find(
			( button ) => button.textContent === 'Connect & Detect'
		);

		await act( async () => {
			fireEvent.click( connectButton );
		} );

		await waitFor( () => {
			expect( window.wp.apiFetch ).toHaveBeenCalledWith( {
				path: '/wp/v2/settings?_fields=connectors_ai_azure_ai_foundry_api_key',
				method: 'POST',
				data: {
					connectors_ai_azure_ai_foundry_api_key: 'test-api-key-abcd',
				},
			} );
			expect( window.wp.apiFetch ).toHaveBeenCalledWith( {
				path: '/wp/v2/settings',
				method: 'POST',
				data: {
					connectors_ai_azure_ai_foundry_endpoint: 'https://test.services.ai.azure.com',
				},
			} );
			expect( window.wp.apiFetch ).toHaveBeenCalledWith( {
				path: '/azure-ai-foundry/v1/detect',
				method: 'POST',
				data: {
					endpoint: 'https://test.services.ai.azure.com',
					api_key: 'test-api-key-abcd',
				},
			} );
		} );
	} );

	it( 'should show what was found and save another default model', async () => {
		const settings = {
			connectors_ai_azure_ai_foundry_api_key: '••••••••••••abcd',
			connectors_ai_azure_ai_foundry_endpoint: 'https://test.services.ai.azure.com',
			connectors_ai_azure_ai_foundry_model_name: 'gpt-4.1',
			connectors_ai_azure_ai_foundry_capabilities: [ 'text_generation' ],
		};
		const found = {
			model_name: 'gpt-4.1, chat=gpt-6.1-terra, gpt-image-2.6-flare',
			capabilities: [ 'text_generation', 'image_generation' ],
			skipped: [ 'gpt-image-1' ],
			deployments: [
				{ name: 'gpt-4.1', model: 'gpt-4.1', type: 'text' },
				{ name: 'chat', model: 'gpt-6.1-terra', type: 'text' },
				{ name: 'gpt-image-2.6-flare', model: 'gpt-image-2.6-flare', type: 'image' },
			],
		};
		window.wp.apiFetch.mockImplementation( async ( { path, data } ) => {
			if ( path.endsWith( '/detect' ) ) {
				return found;
			}
			return { ...settings, ...data };
		} );

		let container;
		await act( async () => {
			container = render( el( registeredConfig.render, { name: 'Azure AI Foundry', description: 'Test' } ) ).container;
		} );
		const click = async ( text ) => act( async () => {
			fireEvent.click( Array.from( container.querySelectorAll( 'button' ) ).find( ( button ) => button.textContent === text ) );
		} );
		await click( 'Edit' );
		await click( 'Refresh' );

		expect( container.textContent ).toContain( 'Deployments found: 3.' );
		expect( container.textContent ).toContain( 'not supported: gpt-image-1.' );
		expect( container.textContent ).toContain( 'chat (gpt-6.1-terra)' );

		const selects = container.querySelectorAll( 'select' );
		expect( selects ).toHaveLength( 1 );
		await act( async () => {
			fireEvent.change( selects[ 0 ], { target: { value: 'chat' } } );
		} );
		expect( window.wp.apiFetch ).toHaveBeenLastCalledWith( {
			path: '/wp/v2/settings',
			method: 'POST',
			data: { connectors_ai_azure_ai_foundry_model_name: 'chat=gpt-6.1-terra, gpt-4.1, gpt-image-2.6-flare' },
		} );
		expect( container.querySelector( 'select' ).value ).toBe( 'chat' );

		Object.assign( found, { model_name: '', capabilities: [], deployments: [] } );
		await click( 'Refresh' );
		expect( container.textContent ).toContain( 'no usable deployments found. Not used' );
		expect( container.textContent ).not.toContain( 'gpt-4.1' );
	} );
} );
