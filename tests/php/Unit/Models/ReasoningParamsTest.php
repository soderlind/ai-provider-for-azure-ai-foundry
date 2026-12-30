<?php
/**
 * Unit tests for the parameters sent to models that reason before they answer.
 */

declare(strict_types=1);

namespace AzureAiFoundry\Tests\Unit\Models;

use AzureAiFoundry\Models\AzureAiFoundryTextGenerationModel;
use AzureAiFoundry\Tests\TestCase;
use Brain\Monkey\Functions;
use ReflectionMethod;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\UserMessage;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;

class ReasoningParamsTest extends TestCase {

	public function test_other_models_get_the_parameters_unchanged(): void {
		$params = $this->params( 'gpt-4.1' );

		$this->assertSame( [ 100, 0.2 ], [ $params['max_tokens'], $params['temperature'] ] );
	}

	public function test_reasoning_models_get_their_own_limit_and_no_sampling(): void {
		$params = $this->params( 'chat' );

		$this->assertSame( 100, $params['max_completion_tokens'] );
		$this->assertArrayNotHasKey( 'max_tokens', $params );
		$this->assertArrayNotHasKey( 'temperature', $params );
	}

	public function test_sampling_is_kept_when_reasoning_is_off(): void {
		$params = $this->params( 'chat', [ 'reasoning_effort' => 'none' ] );

		$this->assertSame( [ 'none', 0.2 ], [ $params['reasoning_effort'], $params['temperature'] ] );
	}

	public function test_logit_bias_and_stop_are_left_out_where_azure_rejects_them(): void {
		$bias = [ 'logit_bias' => [ '50256' => -100 ] ];

		$this->assertArrayNotHasKey( 'logit_bias', $this->params( 'chat', $bias ) );
		$this->assertArrayHasKey( 'logit_bias', $this->params( 'gpt-4.1', $bias ) );
		$this->assertArrayNotHasKey( 'stop', $this->params( 'thinker' ) );
		$this->assertSame( [ 'END' ], $this->params( 'chat' )['stop'] );
	}

	/** @return array<string, mixed> */
	private function params( string $deployment, array $custom = [] ): array {
		Functions\when( 'get_option' )->alias( static fn( string $name, mixed $default = false ): mixed => str_ends_with( $name, '_model_name' ) ? 'gpt-4.1, chat=gpt-6.1-terra, thinker=o4-mini' : $default );
		$config = new ModelConfig();
		$config->setMaxTokens( 100 );
		$config->setTemperature( 0.2 );
		$config->setStopSequences( [ 'END' ] );
		$config->setCustomOptions( $custom );
		$model = new AzureAiFoundryTextGenerationModel(
			new ModelMetadata( $deployment, $deployment, [ CapabilityEnum::textGeneration() ], [] ),
			new ProviderMetadata( 'azure-ai-foundry', 'Azure AI Foundry', ProviderTypeEnum::cloud() )
		);
		$model->setConfig( $config );

		return ( new ReflectionMethod( $model, 'prepareGenerateTextParams' ) )->invoke( $model, [ new UserMessage( [ new MessagePart( 'Hi' ) ] ) ] );
	}
}
