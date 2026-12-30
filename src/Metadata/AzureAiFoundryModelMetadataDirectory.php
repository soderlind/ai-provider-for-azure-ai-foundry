<?php
/**
 * Azure AI Foundry Model Metadata Directory.
 *
 * Lists available models. Uses a user-configured model name, or falls back
 * to querying the /info endpoint, or a sensible default.
 *
 * The Azure AI Foundry Model Inference API supports multiple model types
 * (chat-completion, embeddings) but this plugin currently focuses on
 * chat completions (text generation).
 */

namespace AzureAiFoundry\Metadata;

use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Files\Enums\MediaOrientationEnum;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use AzureAiFoundry\Settings\SettingsManager;

class AzureAiFoundryModelMetadataDirectory implements ModelMetadataDirectoryInterface {

	/** @var list<ModelMetadata>|null */
	private ?array $cached = null;

	/**
	 * List all model metadata entries.
	 *
	 * Uses the saved deployments. Without any, tries to query the /info
	 * endpoint to discover the deployed model.
	 *
	 * @return list<ModelMetadata>
	 */
	public function listModelMetadata(): array {
		if ( null !== $this->cached ) {
			return $this->cached;
		}

		$deployments = Deployments::configured();
		if ( ! $deployments ) {
			$model       = $this->discoverModel() ?? 'azure-ai-foundry-model';
			$deployments = [ $model => $model ];
		}

		$this->cached = $this->buildModels( $deployments );
		return $this->cached;
	}

	/**
	 * Check if a model ID exists.
	 */
	public function hasModelMetadata( string $modelId ): bool {
		foreach ( $this->listModelMetadata() as $meta ) {
			if ( $meta->getId() === $modelId ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Get metadata for a specific model.
	 *
	 * @throws InvalidArgumentException If the model ID is not found.
	 */
	public function getModelMetadata( string $modelId ): ModelMetadata {
		foreach ( $this->listModelMetadata() as $meta ) {
			if ( $meta->getId() === $modelId ) {
				return $meta;
			}
		}
		throw new InvalidArgumentException( 'Unknown model: ' . esc_html( $modelId ) );
	}

	/**
	 * Try to discover the deployed model via the /info endpoint.
	 *
	 * GET {endpoint}/info?api-version={version}
	 * Returns: { "model_name": "...", "model_type": "chat-completion|embeddings", "model_provider_name": "..." }
	 *
	 * @return string|null The model name.
	 */
	private function discoverModel(): ?string {
		$settings    = SettingsManager::instance();
		$endpoint    = $settings->get_endpoint();
		$api_key     = $settings->get_real_api_key();
		$api_version = \AzureAiFoundry\Provider\AzureAiFoundryProvider::MODEL_INFERENCE_API_VERSION;

		if ( empty( $endpoint ) || empty( $api_key ) ) {
			return null;
		}

		$url = rtrim( $endpoint, '/' ) . '/info?api-version=' . rawurlencode( $api_version );

		$response = wp_remote_get( $url, [
			'headers' => [
				'api-key'      => $api_key,
				'Content-Type' => 'application/json',
			],
			'timeout' => 10,
		] );

		if ( is_wp_error( $response ) ) {
			return null;
		}

		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['model_name'] ) ) {
			return null;
		}

		return sanitize_text_field( $body['model_name'] );
	}

	/**
	 * One model for each deployment whose capability is turned on.
	 *
	 * WordPress uses the first one that fits a prompt, so the order decides the default.
	 *
	 * @param array<string, string> $deployments Model by deployment name.
	 * @return list<ModelMetadata>
	 */
	private function buildModels( array $deployments ): array {
		$enabled = SettingsManager::instance()->get_capabilities();
		$types   = array_filter(
			[
				'text'      => array_intersect( [ 'text_generation', 'chat_history' ], $enabled ) ? [ CapabilityEnum::textGeneration(), CapabilityEnum::chatHistory() ] : null,
				'image'     => in_array( 'image_generation', $enabled, true ) ? [ CapabilityEnum::imageGeneration() ] : null,
				'embedding' => in_array( 'embedding_generation', $enabled, true ) ? [ CapabilityEnum::embeddingGeneration() ] : null,
				'tts'       => in_array( 'text_to_speech_conversion', $enabled, true ) ? [ CapabilityEnum::textToSpeechConversion() ] : null,
			]
		);

		$models = [];
		foreach ( $deployments as $name => $model ) {
			$capabilities = $types[ Deployments::type_of( $model ) ?? '' ] ?? null;
			if ( $capabilities ) {
				$models[] = $this->buildModel( (string) $name, $model, $capabilities );
			}
		}

		// No name fits what is turned on, so trust the settings about the first deployment.
		return $models ?: [ $this->buildModel( (string) array_key_first( $deployments ), (string) reset( $deployments ), reset( $types ) ?: [ CapabilityEnum::textGeneration(), CapabilityEnum::chatHistory() ] ) ];
	}

	/**
	 * @param list<CapabilityEnum> $capabilities Capabilities of the model.
	 */
	private function buildModel( string $name, string $model, array $capabilities ): ModelMetadata {
		$options = $this->buildSupportedOptionsForCapabilities( $capabilities );
		if ( $capabilities[0]->isImageGeneration() ) {
			$options = array_merge( $options, self::imageShapeOptions( $model ) );
		}
		return new ModelMetadata( $name, $name === $model ? $name : "$name ($model)", $capabilities, $options );
	}

	/**
	 * Build supported options based on the active capabilities.
	 *
	 * Including outputModalities is critical — without it the SDK's
	 * PromptBuilder rejects the model.
	 *
	 * @param list<CapabilityEnum> $capabilities
	 * @return list<SupportedOption>
	 */
	private function buildSupportedOptionsForCapabilities( array $capabilities ): array {
		$options = [];

		$has_text      = false;
		$has_image     = false;
		$has_embedding = false;
		$has_tts       = false;
		foreach ( $capabilities as $cap ) {
			if ( $cap->isTextGeneration() ) {
				$has_text = true;
			}
			if ( $cap->isImageGeneration() ) {
				$has_image = true;
			}
			if ( $cap->isEmbeddingGeneration() ) {
				$has_embedding = true;
			}
			if ( $cap->isTextToSpeechConversion() ) {
				$has_tts = true;
			}
		}

		if ( $has_text ) {
			$options[] = new SupportedOption(
				OptionEnum::inputModalities(),
				[
					[ ModalityEnum::text() ],
					[ ModalityEnum::text(), ModalityEnum::image() ],
					[ ModalityEnum::text(), ModalityEnum::image(), ModalityEnum::audio() ],
					[ ModalityEnum::text(), ModalityEnum::document() ],
					[ ModalityEnum::text(), ModalityEnum::image(), ModalityEnum::document() ],
				]
			);
			$options[] = new SupportedOption(
				OptionEnum::outputModalities(),
				[ [ ModalityEnum::text() ] ]
			);
			$options[] = new SupportedOption( OptionEnum::systemInstruction() );
			$options[] = new SupportedOption( OptionEnum::temperature() );
			$options[] = new SupportedOption( OptionEnum::maxTokens() );
			$options[] = new SupportedOption( OptionEnum::topP() );
			$options[] = new SupportedOption( OptionEnum::topK() );
			$options[] = new SupportedOption( OptionEnum::candidateCount() );
			$options[] = new SupportedOption( OptionEnum::stopSequences() );
			$options[] = new SupportedOption( OptionEnum::presencePenalty() );
			$options[] = new SupportedOption( OptionEnum::frequencyPenalty() );
			$options[] = new SupportedOption( OptionEnum::logprobs() );
			$options[] = new SupportedOption( OptionEnum::topLogprobs() );
			$options[] = new SupportedOption( OptionEnum::outputMimeType(), [ 'text/plain', 'application/json' ] );
			$options[] = new SupportedOption( OptionEnum::outputSchema() );
			$options[] = new SupportedOption( OptionEnum::functionDeclarations() );
			$options[] = new SupportedOption( OptionEnum::webSearch() );
			$options[] = new SupportedOption( OptionEnum::customOptions() );
		}

		if ( $has_image && ! $has_text ) {
			$options[] = new SupportedOption(
				OptionEnum::inputModalities(),
				[ [ ModalityEnum::text() ] ]
			);
			$options[] = new SupportedOption(
				OptionEnum::outputModalities(),
				[ [ ModalityEnum::image() ] ]
			);
			$options[] = new SupportedOption( OptionEnum::outputFileType() );
			$options[] = new SupportedOption( OptionEnum::customOptions() );
		}

		if ( $has_embedding ) {
			$options[] = new SupportedOption(
				OptionEnum::inputModalities(),
				[ [ ModalityEnum::text() ] ]
			);
			$options[] = new SupportedOption( OptionEnum::outputMimeType(), [ 'application/json', 'application/base64' ] );
			$options[] = new SupportedOption( OptionEnum::customOptions() );
		}

		if ( $has_tts ) {
			$options[] = new SupportedOption(
				OptionEnum::inputModalities(),
				[ [ ModalityEnum::text() ] ]
			);
			$options[] = new SupportedOption(
				OptionEnum::outputModalities(),
				[ [ ModalityEnum::audio() ] ]
			);
			$options[] = new SupportedOption( OptionEnum::customOptions() );
		}

		return $options;
	}

	/**
	 * Image shapes a model supports, judged by its name.
	 *
	 * An unknown model gets no shape options, because the wrong
	 * size makes Azure reject the whole request.
	 *
	 * @param string $model Model name, e.g. "gpt-image-1" or "dall-e-3-3.0".
	 * @return list<SupportedOption>
	 */
	private static function imageShapeOptions( string $model ): array {
		$model = strtolower( $model );
		$all        = [ MediaOrientationEnum::square(), MediaOrientationEnum::landscape(), MediaOrientationEnum::portrait() ];

		[ $orientations, $ratios ] = match ( true ) {
			str_starts_with( $model, 'gpt-image' ) => [ $all, [ '1:1', '3:2', '2:3' ] ],
			str_starts_with( $model, 'dall-e-3' )  => [ $all, [ '1:1', '7:4', '4:7' ] ],
			str_starts_with( $model, 'dall-e-2' )  => [ [ MediaOrientationEnum::square() ], [ '1:1' ] ],
			default                                     => [ [], [] ],
		};

		return $orientations ? [
			new SupportedOption( OptionEnum::outputMediaOrientation(), $orientations ),
			new SupportedOption( OptionEnum::outputMediaAspectRatio(), $ratios ),
		] : [];
	}
}
