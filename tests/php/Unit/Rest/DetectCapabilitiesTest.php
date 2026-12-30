<?php
/**
 * Unit tests for finding deployments.
 */

declare(strict_types=1);

namespace AzureAiFoundry\Tests\Unit\Rest;

use AzureAiFoundry\Rest\DetectCapabilitiesController;
use AzureAiFoundry\Tests\TestCase;
use Brain\Monkey\Functions;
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
}
