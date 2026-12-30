<?php
/**
 * Unit tests for the answer format sent to Azure.
 */

declare(strict_types=1);

namespace AzureAiFoundry\Tests\Unit\Models;

use AzureAiFoundry\Models\AzureAiFoundryTextGenerationModel;
use AzureAiFoundry\Tests\TestCase;
use ReflectionMethod;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;

class ResponseFormatTest extends TestCase {

	private const SCHEMA = [
		'type'                 => 'object',
		'properties'           => [ 'title' => [ 'type' => 'string' ] ],
		'required'             => [ 'title' ],
		'additionalProperties' => false,
	];

	public function test_schema_gets_the_name_azure_requires(): void {
		$this->assertSame(
			[ 'type' => 'json_schema', 'json_schema' => [ 'name' => 'response_schema', 'schema' => self::SCHEMA, 'strict' => true ] ],
			$this->responseFormat( self::SCHEMA )
		);
	}

	public function test_wrapped_schema_is_sent_unchanged(): void {
		$wrapped = [ 'name' => 'mine', 'schema' => self::SCHEMA ];

		$this->assertSame( [ 'type' => 'json_schema', 'json_schema' => $wrapped ], $this->responseFormat( $wrapped ) );
	}

	public function test_json_without_a_schema(): void {
		$this->assertSame( [ 'type' => 'json_object' ], $this->responseFormat( null ) );
	}

	/** @return array<string, mixed> */
	private function responseFormat( ?array $schema ): array {
		$model = new AzureAiFoundryTextGenerationModel(
			new ModelMetadata( 'gpt-4.1', 'gpt-4.1', [ CapabilityEnum::textGeneration() ], [] ),
			new ProviderMetadata( 'azure-ai-foundry', 'Azure AI Foundry', ProviderTypeEnum::cloud() )
		);

		return ( new ReflectionMethod( $model, 'prepareResponseFormatParam' ) )->invoke( $model, $schema );
	}
}
