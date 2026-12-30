<?php
/**
 * Unit tests for finding deployments.
 */

declare(strict_types=1);

namespace AzureAiFoundry\Tests\Unit\Rest;

use AzureAiFoundry\Rest\DetectCapabilitiesController;
use AzureAiFoundry\Tests\TestCase;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionMethod;

class DetectCapabilitiesTest extends TestCase {

	#[TestWith( [ 400, true ], 'an image model rejects a chat request' )]
	#[TestWith( [ 404, false ], 'not deployed' )]
	#[TestWith( [ 410, false ], 'retired' )]
	public function test_deployment_counts_only_when_it_can_answer( int $status, bool $exists ): void {
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_post' )->justReturn( [] );
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( $status );

		$probe = new ReflectionMethod( DetectCapabilitiesController::class, 'probe_deployment_exists' );

		$this->assertSame( $exists, $probe->invoke( null, 'https://example.services.ai.azure.com', 'key', 'gpt-image-1' ) );
	}

	public function test_detecting_again_keeps_the_chosen_default_without_azures_list(): void {
		$saved = $this->detect(
			'gpt-4o, gpt-4.1',
			static fn( string $url ): array => match ( true ) {
				str_contains( $url, '/openai/models' )                                  => [ 200, [ 'data' => [ [ 'id' => 'gpt-4.1', 'capabilities' => [ 'chat_completion' => true ] ] ] ] ],
				(bool) preg_match( '#/deployments/gpt-4(\.1|o)/#', $url )               => [ 200, [] ],
				default                                                                 => [ 404, [] ],
			}
		);

		$this->assertSame( 'gpt-4o, gpt-4.1', $saved['model_name'] );
	}

	public function test_only_retired_deployments_clears_the_saved_ones(): void {
		$saved = $this->detect(
			'gpt-image-1',
			static fn( string $url ): array => str_contains( $url, '/openai/deployments?' )
				? [ 200, [ 'data' => [ [ 'id' => 'gpt-image-1', 'model' => 'gpt-image-1', 'status' => 'failed' ] ] ] ]
				: throw new \RuntimeException( "Unexpected request: $url" )
		);

		$this->assertSame( [ 'model_name' => '', 'capabilities' => [] ], $saved );
		$this->assertSame( [ 'gpt-image-1' ], $this->response['skipped'] );
	}

	private array $response = [];

	/**
	 * Run detection against a simulated Azure.
	 *
	 * @param callable(string): array{int, array} $azure Status and body for a URL.
	 * @return array<string, mixed> What was saved.
	 */
	private function detect( string $configured, callable $azure ): array {
		$saved = [];
		Functions\when( 'get_option' )->alias( static fn( string $name, mixed $default = false ): mixed => str_ends_with( $name, '_model_name' ) ? $configured : $default );
		Functions\when( 'update_option' )->alias(
			static function ( string $name, mixed $value ) use ( &$saved ): bool {
				$saved[ str_replace( 'connectors_ai_azure_ai_foundry_', '', $name ) ] = $value;
				return true;
			}
		);
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_get' )->alias( $azure );
		Functions\when( 'wp_remote_post' )->alias( $azure );
		Functions\when( 'wp_remote_retrieve_response_code' )->alias( static fn( array $response ): int => $response[0] );
		Functions\when( 'wp_remote_retrieve_body' )->alias( static fn( array $response ): string => (string) json_encode( $response[1] ) );

		$request = Mockery::mock( 'WP_REST_Request' );
		$request->shouldReceive( 'get_param' )->andReturnUsing( static fn( string $name ): string => 'endpoint' === $name ? 'https://example.services.ai.azure.com' : 'key' );
		Mockery::mock( 'overload:WP_REST_Response' )->shouldReceive( '__construct' )->andReturnUsing( function ( array $data ): void {
			$this->response = $data;
		} );
		DetectCapabilitiesController::handle( $request );
		return $saved;
	}
}
