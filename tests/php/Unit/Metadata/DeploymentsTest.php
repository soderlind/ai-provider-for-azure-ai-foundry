<?php
/**
 * Unit tests for deployments: the setting, Azure's list, and the models WordPress gets.
 */

declare(strict_types=1);

namespace AzureAiFoundry\Tests\Unit\Metadata;

use AzureAiFoundry\Metadata\AzureAiFoundryModelMetadataDirectory;
use AzureAiFoundry\Metadata\Deployments;
use AzureAiFoundry\Tests\TestCase;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\TestWith;

class DeploymentsTest extends TestCase {

	public function test_setting_keeps_order_and_models(): void {
		$setting     = 'gpt-4.1, pictures=gpt-image-2.6-flare,,gpt-4.1=other, tts-hd';
		$deployments = [ 'gpt-4.1' => 'gpt-4.1', 'pictures' => 'gpt-image-2.6-flare', 'tts-hd' => 'tts-hd' ];

		$this->assertSame( $deployments, Deployments::parse( $setting ) );
		$this->assertSame( 'gpt-4.1, pictures=gpt-image-2.6-flare, tts-hd', Deployments::format( $deployments ) );
	}

	#[TestWith( [ 'gpt-6.1-terra', 'text' ] )]
	#[TestWith( [ 'gpt-chat-latest', 'text' ] )]
	#[TestWith( [ 'my-deployment', 'text' ] )]
	#[TestWith( [ 'GPT-Image-2.6-Flare', 'image' ] )]
	#[TestWith( [ 'text-embedding-3-small', 'embedding' ] )]
	#[TestWith( [ 'gpt-4o-mini-tts', 'tts' ] )]
	#[TestWith( [ 'gpt-5.1-codex-mini', null ] )]
	#[TestWith( [ 'gpt-5.4-pro', null ] )]
	#[TestWith( [ 'gpt-audio-1.5', null ] )]
	#[TestWith( [ 'gpt-4o-transcribe-diarize', null ] )]
	#[TestWith( [ 'sora', null ] )]
	#[TestWith( [ 'gpt-35-turbo-instruct', null ] )]
	#[TestWith( [ 'computer-use-preview', null ] )]
	public function test_type_of_model( string $model, ?string $type ): void {
		$this->assertSame( $type, Deployments::type_of( $model ) );
	}

	public function test_fetch_leaves_out_retired_and_unsupported_models(): void {
		$this->azure( 200, [
			[ 'id' => 'chat', 'model' => 'gpt-4.1-mini', 'status' => 'succeeded' ],
			[ 'id' => 'gpt-image-1', 'model' => 'gpt-image-1', 'status' => 'failed' ],
			[ 'id' => 'gpt-audio-1.5', 'model' => 'gpt-audio-1.5', 'status' => 'succeeded' ],
		] );

		$this->assertSame(
			[ 'usable' => [ 'chat' => 'gpt-4.1-mini' ], 'skipped' => [ 'gpt-image-1', 'gpt-audio-1.5' ] ],
			Deployments::fetch( 'https://example.services.ai.azure.com/api/projects/mine', 'key' )
		);
	}

	public function test_fetch_gives_nothing_when_azure_has_no_list(): void {
		$this->azure( 404, [] );

		$this->assertNull( Deployments::fetch( 'https://example.services.ai.azure.com', 'key' ) );
	}

	public function test_saved_order_comes_first_and_new_models_newest_first(): void {
		$names = [ 'gpt-4o', 'gpt-5.1-chat', 'gpt-4.1', 'gpt-6-luna', 'gpt-6.1-terra', 'gpt-4.1-mini' ];
		$found = array_combine( $names, $names );
		$found['gpt-5.1-chat'] = 'gpt-chat-latest';

		$this->assertSame(
			[ 'gpt-6.1-terra', 'gpt-6-luna', 'gpt-4.1', 'gpt-4.1-mini', 'gpt-4o', 'gpt-5.1-chat' ],
			array_keys( Deployments::order( $found, [] ) )
		);
		$ordered = Deployments::order( $found, [ 'gone' => 'gone', 'gpt-4o' => 'gpt-4o', 'gpt-5.1-chat' => 'gpt-5.1-chat' ] );
		$this->assertSame( [ 'gpt-4o', 'gpt-5.1-chat', 'gpt-6.1-terra' ], array_slice( array_keys( $ordered ), 0, 3 ) );
		$this->assertSame( 'gpt-chat-latest', $ordered['gpt-5.1-chat'], 'The model comes from Azure.' );
	}

	public function test_every_usable_deployment_becomes_a_model(): void {
		$this->assertSame(
			[
				'gpt-6.1-terra' => 'text_generation',
				'chat'          => 'text_generation',
				'pictures'      => 'image_generation',
			],
			$this->models( 'gpt-6.1-terra, chat=gpt-4.1-mini, pictures=gpt-image-2.6-flare, text-embedding-3-small, gpt-audio-1.5', [ 'text_generation', 'chat_history', 'image_generation' ] )
		);
	}

	public function test_first_deployment_is_used_when_no_name_fits(): void {
		$this->assertSame( [ 'my-pictures' => 'image_generation' ], $this->models( 'my-pictures', [ 'image_generation' ] ) );
		$this->assertSame( [ 'gpt-5.1-codex' => 'text_generation' ], $this->models( 'gpt-5.1-codex', [] ) );
	}

	/** @return array<string, string> First capability by model ID. */
	private function models( string $setting, array $capabilities ): array {
		Functions\when( 'get_option' )->alias(
			static fn( string $name, mixed $default = false ): mixed => str_ends_with( $name, '_model_name' ) ? $setting
				: ( str_ends_with( $name, '_capabilities' ) ? $capabilities : $default )
		);

		$models = [];
		foreach ( ( new AzureAiFoundryModelMetadataDirectory() )->listModelMetadata() as $model ) {
			$models[ $model->getId() ] = $model->getSupportedCapabilities()[0]->value;
		}
		return $models;
	}

	private function azure( int $status, array $deployments ): void {
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\expect( 'wp_remote_get' )->once()->with( 'https://example.services.ai.azure.com/openai/deployments?api-version=2022-12-01', \Mockery::type( 'array' ) )->andReturn( [] );
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( $status );
		Functions\when( 'wp_remote_retrieve_body' )->justReturn( (string) json_encode( [ 'data' => $deployments ] ) );
	}
}
