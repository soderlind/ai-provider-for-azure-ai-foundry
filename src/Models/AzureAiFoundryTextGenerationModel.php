<?php
/**
 * Azure AI Foundry Text Generation Model.
 *
 * The Azure AI Foundry Model Inference API uses an OpenAI-compatible
 * chat/completions format. We extend the SDK's abstract class and
 * override only createRequest() to target the Foundry endpoint.
 */

namespace AzureAiFoundry\Models;

use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleTextGenerationModel;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use AzureAiFoundry\Metadata\Deployments;
use AzureAiFoundry\Provider\AzureAiFoundryProvider;

class AzureAiFoundryTextGenerationModel extends AbstractOpenAiCompatibleTextGenerationModel {

	/**
	 * Override the request to target an Azure OpenAI deployment.
	 *
	 * Routes through the Azure OpenAI API surface:
	 *   {resource_root}/openai/deployments/{deployment}/{path}?api-version=...
	 *
	 * The deployment name comes from model metadata (resolved by the
	 * metadata directory from the comma-separated model list).
	 *
	 * @param HttpMethodEnum $method  The HTTP method.
	 * @param string         $path    The API path (e.g. 'chat/completions').
	 * @param array          $headers Optional headers.
	 * @param mixed          $data    Optional request data.
	 * @return Request The request object.
	 */
	protected function createRequest( HttpMethodEnum $method, string $path, array $headers = [], $data = null ): Request {
		$resource_root = AzureAiFoundryProvider::resourceRootUrl();
		$deployment    = $this->metadata()->getId();
		$api_version   = AzureAiFoundryProvider::openAiApiVersion();

		$url = $resource_root
			. '/openai/deployments/' . rawurlencode( $deployment )
			. '/' . ltrim( $path, '/' )
			. '?api-version=' . rawurlencode( $api_version );

		return new Request(
			$method,
			$url,
			$headers,
			$data,
			$this->getRequestOptions()
		);
	}

	/**
	 * Adjust the parameters for models that reason before they answer.
	 *
	 * They count reasoning in the token limit, under another name, and reject
	 * the settings that control sampling. Those are left out, so prompts that
	 * work with other models work here too. With the custom option
	 * reasoning_effort set to "none" the model doesn't reason and accepts them.
	 *
	 * @param array $prompt The prompt messages.
	 * @return array<string, mixed> The request parameters.
	 */
	protected function prepareGenerateTextParams( array $prompt ): array {
		$params = parent::prepareGenerateTextParams( $prompt );
		$model  = Deployments::model_of( $this->metadata()->getId() );
		if ( ! Deployments::reasons( $model ) ) {
			return $params;
		}
		if ( isset( $params['max_tokens'] ) ) {
			$params['max_completion_tokens'] = $params['max_tokens'];
			unset( $params['max_tokens'] );
		}
		if ( 'none' !== ( $params['reasoning_effort'] ?? null ) ) {
			unset( $params['temperature'], $params['top_p'], $params['presence_penalty'], $params['frequency_penalty'], $params['logprobs'], $params['top_logprobs'], $params['logit_bias'] );
		}
		if ( preg_match( '/^(o3|o4-mini)/i', $model ) ) {
			unset( $params['stop'] );
		}
		return $params;
	}

	/**
	 * Wrap the output schema the way Azure requires.
	 *
	 * The parent sends the bare schema, which Azure rejects because the name is
	 * missing. A schema that is already wrapped is sent as it is.
	 *
	 * @param array<string, mixed>|null $outputSchema The output schema.
	 * @return array<string, mixed> The response_format parameter.
	 */
	protected function prepareResponseFormatParam( ?array $outputSchema ): array {
		if ( null === $outputSchema || isset( $outputSchema['name'], $outputSchema['schema'] ) ) {
			return parent::prepareResponseFormatParam( $outputSchema );
		}

		return [
			'type'        => 'json_schema',
			'json_schema' => [
				'name'   => 'response_schema',
				'schema' => $outputSchema,
				'strict' => true,
			],
		];
	}
}
