<?php
/**
 * Plugin Name: AI Provider for Azure AI Foundry
 * Plugin URI:  https://github.com/soderlind/azure-ai-foundry
 * Description: Connect WordPress to Azure AI Foundry Model Inference API for text generation, embeddings, and more.
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Version: 1.2.7
 * Author: Per Søderlind
 * Author URI: https://soderlind.no/
 * License: GPL-2.0-or-later
 * Text Domain: ai-provider-for-azure-ai-foundry
 */

namespace AzureAiFoundry;

use WordPress\AiClient\AiClient;
use AzureAiFoundry\Provider\AzureAiFoundryProvider;
use AzureAiFoundry\Settings\ConnectorSettings;
use AzureAiFoundry\Settings\SettingsManager;
use AzureAiFoundry\Rest\DetectCapabilitiesController;

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

define( 'AZURE_AI_FOUNDRY_VERSION', '1.2.7' );
define( 'AZURE_AI_FOUNDRY_FILE', __FILE__ );
define( 'AZURE_AI_FOUNDRY_AI_PLUGIN_SENTINEL_ID', 'azure_ai_foundry_status' );
define( 'AZURE_AI_FOUNDRY_AI_PLUGIN_SENTINEL_OPTION', 'connectors_ai_azure_ai_foundry_status_api_key' );

require_once __DIR__ . '/src/autoload.php';

/**
 * Detect whether the loaded ProviderMetadata class is missing methods
 * required by WordPress 7.0, which happens when the old "AI Experiments"
 * plugin ships an outdated php-ai-client via the Jetpack autoloader.
 *
 * @return bool True if the conflict is detected.
 */
function has_ai_client_version_conflict(): bool {
	if ( ! class_exists( \WordPress\AiClient\Providers\DTO\ProviderMetadata::class) ) {
		return false;
	}
	return ! method_exists(
		\WordPress\AiClient\Providers\DTO\ProviderMetadata::class,
		'getAuthenticationMethod'
	);
}

/**
 * Show an admin notice when a conflicting php-ai-client version is detected.
 */
function show_ai_client_conflict_notice(): void {
	if ( ! has_ai_client_version_conflict() ) {
		return;
	}
	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__(
			'Azure AI Foundry Connector: A conflicting AI client library was detected. Please deactivate the "AI Experiments" plugin — its outdated library overrides the version built into WordPress 7.0.',
			'ai-provider-for-azure-ai-foundry'
		)
	);
}
add_action( 'admin_notices', __NAMESPACE__ . '\\show_ai_client_conflict_notice' );
add_action( 'network_admin_notices', __NAMESPACE__ . '\\show_ai_client_conflict_notice' );

/**
 * Register the provider with the AI Client registry early.
 */
function register_provider(): void {
	if ( ! class_exists( AiClient::class) ) {
		return;
	}

	$registry = AiClient::defaultRegistry();

	if ( ! $registry->hasProvider( AzureAiFoundryProvider::class) ) {
		$registry->registerProvider( AzureAiFoundryProvider::class);
	}
}
add_action( 'init', __NAMESPACE__ . '\\register_provider', 5 );

/**
 * Configure authentication after WP loads credentials.
 *
 * Runs at priority 30, after core connector key binding (priority 20).
 */
function setup_authentication(): void {
	if ( ! class_exists( AiClient::class) ) {
		return;
	}

	$api_key = ConnectorSettings::get_real_api_key();

	if ( empty( $api_key ) ) {
		$env_key = SettingsManager::instance()->resolve_env( 'AZURE_AI_FOUNDRY_API_KEY' );
		if ( '' !== $env_key ) {
			$api_key = $env_key;
		}
	}

	if ( ! empty( $api_key ) ) {
		AiClient::defaultRegistry()->setProviderRequestAuthentication(
			'azure-ai-foundry',
			new Http\AzureAiFoundryRequestAuthentication( $api_key )
		);
	}
}
add_action( 'init', __NAMESPACE__ . '\\setup_authentication', 30 );

/**
 * Register connector settings.
 */
add_action( 'init', [ ConnectorSettings::class, 'register' ] );

/**
 * Register the detect-capabilities REST endpoint.
 */
add_action( 'rest_api_init', [ DetectCapabilitiesController::class, 'register' ] );

/**
 * Register the connector JS module.
 *
 * Only @wordpress/connectors is a script module dependency.
 * Classic-script packages are accessed via window.wp.* globals.
 */
function register_connector_module(): void {
	wp_register_script_module(
		'azure-ai-foundry/connectors',
		plugins_url( 'build/connectors.js', AZURE_AI_FOUNDRY_FILE ),
		[
			[
				'id'     => '@wordpress/connectors',
				'import' => 'dynamic',
			],
		],
		AZURE_AI_FOUNDRY_VERSION
	);
}
add_action( 'init', __NAMESPACE__ . '\\register_connector_module' );

/**
 * Give the settings page the saved deployments with their types.
 */
function connector_module_data( array $data ): array {
	$data['deployments'] = Metadata\Deployments::describe( Metadata\Deployments::configured() );
	return $data;
}
add_filter( 'script_module_data_azure-ai-foundry/connectors', __NAMESPACE__ . '\\connector_module_data' );

/**
 * Enqueue on the Connectors page only (hook both page variants).
 */
function enqueue_connector_module(): void {
	wp_enqueue_script_module( 'azure-ai-foundry/connectors' );
}
add_action( 'options-connectors-wp-admin_init', __NAMESPACE__ . '\\enqueue_connector_module' );
add_action( 'connectors-wp-admin_init', __NAMESPACE__ . '\\enqueue_connector_module' );

/**
 * Remove the internal AI-plugin compatibility connector from the UI payload.
 *
 * The connector remains in the server-side registry so wp_get_connectors()
 * can see it, but it should never be shown in Settings -> Connectors.
 *
 * @param array $data Script module data.
 * @return array
 */
function filter_connector_script_data( array $data ): array {
	if ( isset( $data[ 'connectors' ][ AZURE_AI_FOUNDRY_AI_PLUGIN_SENTINEL_ID ] ) ) {
		unset( $data[ 'connectors' ][ AZURE_AI_FOUNDRY_AI_PLUGIN_SENTINEL_ID ] );
	}

	return $data;
}
add_filter( 'script_module_data_options-connectors-wp-admin', __NAMESPACE__ . '\\filter_connector_script_data' );
add_filter( 'script_module_data_connectors-wp-admin', __NAMESPACE__ . '\\filter_connector_script_data' );

/**
 * Unregister from the connector registry so core does not manage our API key.
 *
 * This prevents double-masking, failed key validation (our provider needs an
 * endpoint URL before it can validate), and duplicate setting registration.
 *
 * @param \WP_Connector_Registry $registry Connector registry instance.
 */
function unregister_from_connector_registry( \WP_Connector_Registry $registry ): void {
	if ( $registry->is_registered( 'azure-ai-foundry' ) ) {
		$registry->unregister( 'azure-ai-foundry' );
	}

	if ( ! $registry->is_registered( AZURE_AI_FOUNDRY_AI_PLUGIN_SENTINEL_ID ) ) {
		$registry->register(
			AZURE_AI_FOUNDRY_AI_PLUGIN_SENTINEL_ID,
			[
				'name'           => __( 'Azure AI Foundry Status', 'ai-provider-for-azure-ai-foundry' ),
				'description'    => __( 'Internal compatibility connector for AI plugin detection.', 'ai-provider-for-azure-ai-foundry' ),
				'type'           => 'ai_provider',
				'authentication' => [
					'method'       => 'api_key',
					'setting_name' => AZURE_AI_FOUNDRY_AI_PLUGIN_SENTINEL_OPTION,
				],
			]
		);
	}
}
add_action( 'wp_connectors_init', __NAMESPACE__ . '\\unregister_from_connector_registry' );

/**
 * Sync an internal sentinel option so the AI plugin sees a configured connector.
 *
 * The AI plugin checks wp_get_connectors() for ai_provider entries with a
 * non-empty API-key option. Because this provider unregisters its visible
 * connector to keep a custom UI, we expose a hidden compatibility connector
 * instead and toggle its generated option based on real configuration.
 */
function sync_ai_plugin_credential_sentinel(): void {
	$has_api_key  = '' !== SettingsManager::instance()->get_real_api_key();
	$has_endpoint = '' !== SettingsManager::instance()->get_endpoint();
	$current      = get_option( AZURE_AI_FOUNDRY_AI_PLUGIN_SENTINEL_OPTION, '' );

	if ( $has_api_key && $has_endpoint ) {
		if ( '1' !== $current ) {
			update_option( AZURE_AI_FOUNDRY_AI_PLUGIN_SENTINEL_OPTION, '1' );
		}
		return;
	}

	if ( '' !== $current ) {
		delete_option( AZURE_AI_FOUNDRY_AI_PLUGIN_SENTINEL_OPTION );
	}
}
add_action( 'init', __NAMESPACE__ . '\\sync_ai_plugin_credential_sentinel', 35 );

/**
 * Prepend Azure AI Foundry text-generation models to the AI plugin's preferred list.
 *
 * Without this, the AI plugin's PromptBuilder ignores Azure models when
 * selecting a provider for text generation, since they are not in the
 * default preferred list (which only covers OpenAI, Google, and Anthropic).
 *
 * @param array<int, array{string, string}> $preferred The current preferred models.
 * @return array<int, array{string, string}>
 */
function prepend_azure_preferred_text_models( array $preferred ): array {
	try {
		$dir    = AzureAiFoundryProvider::modelMetadataDirectory();
		$models = $dir->listModelMetadata();
	} catch ( \Exception $e ) {
		return $preferred;
	}

	$azure = [];
	foreach ( $models as $meta ) {
		foreach ( $meta->getSupportedCapabilities() as $cap ) {
			if ( $cap->isTextGeneration() ) {
				$azure[] = [ 'azure-ai-foundry', $meta->getId() ];
				break;
			}
		}
	}

	return array_merge( $azure, $preferred );
}
add_filter( 'wpai_preferred_text_models', __NAMESPACE__ . '\\prepend_azure_preferred_text_models' );
