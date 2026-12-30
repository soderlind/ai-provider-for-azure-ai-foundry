<?php
/**
 * Unit tests for the shape of generated images: what a deployment supports, and the size sent to Azure.
 */

declare(strict_types=1);

namespace AzureAiFoundry\Tests\Unit\Models;

use AzureAiFoundry\Metadata\AzureAiFoundryModelMetadataDirectory;
use AzureAiFoundry\Models\AzureAiFoundryImageGenerationModel;
use AzureAiFoundry\Tests\TestCase;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use WordPress\AiClient\Files\Enums\MediaOrientationEnum;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\UserMessage;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\Contracts\HttpTransporterInterface;
use WordPress\AiClient\Providers\Http\Contracts\RequestAuthenticationInterface;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\ModelRequirements;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;

class ImageShapeTest extends TestCase {

	/**
	 * @return array<string, array{string, string, ?string}> Deployment, orientation, and the size or null when unsupported.
	 */
	public static function shapes(): array {
		return [
			'gpt-image landscape' => [ 'gpt-image-1', 'landscape', '1536x1024' ],
			'gpt-image portrait'  => [ 'GPT-Image-1.5', 'portrait', '1024x1536' ],
			'dall-e-3 landscape'  => [ 'dall-e-3-3.0', 'landscape', '1792x1024' ],
			'dall-e-3 portrait'   => [ 'dall-e-3', 'portrait', '1024x1792' ],
			'dall-e-3 square'     => [ 'dall-e-3', 'square', '1024x1024' ],
			'dall-e-2 landscape'  => [ 'dall-e-2', 'landscape', null ],
			'unknown deployment'  => [ 'my-pictures', 'landscape', null ],
		];
	}

	#[DataProvider( 'shapes' )]
	public function test_orientation_is_matched_and_sent( string $deployment, string $orientation, ?string $size ): void {
		$config = new ModelConfig();
		$config->setOutputMediaOrientation( MediaOrientationEnum::from( $orientation ) );
		$model = $this->imageModel( $deployment );

		$this->assertSame( null !== $size, $this->supports( $model, $config ) );
		$this->assertTrue( $this->supports( $model, new ModelConfig() ), 'Images without a shape must always be supported.' );

		if ( null !== $size ) {
			$this->assertSame( $size, $this->sentBody( $model, $config )['size'] ?? null );
		}
	}

	public function test_no_size_is_sent_without_a_shape(): void {
		$this->assertArrayNotHasKey( 'size', $this->sentBody( $this->imageModel( 'gpt-image-1' ), new ModelConfig() ) );
	}

	private function imageModel( string $deployment ): ModelMetadata {
		Functions\when( 'get_option' )->alias(
			static fn( string $name, mixed $default = false ): mixed => match ( true ) {
				str_ends_with( $name, '_model_name' )   => $deployment,
				str_ends_with( $name, '_capabilities' ) => [ 'image_generation' ],
				str_ends_with( $name, '_endpoint' )     => 'https://example.services.ai.azure.com',
				default                                 => $default,
			}
		);
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );

		return ( new AzureAiFoundryModelMetadataDirectory() )->listModelMetadata()[0];
	}

	private function supports( ModelMetadata $model, ModelConfig $config ): bool {
		return ModelRequirements::fromPromptData( CapabilityEnum::imageGeneration(), $this->prompt(), $config )->areMetBy( $model );
	}

	/** @return array<string, mixed> The body of the request the model sends. */
	private function sentBody( ModelMetadata $metadata, ModelConfig $config ): array {
		$sent      = null;
		$transport = Mockery::mock( HttpTransporterInterface::class );
		$transport->shouldReceive( 'send' )->once()->andReturnUsing(
			static function ( Request $request ) use ( &$sent ): Response {
				$sent = $request;
				return new Response( 200, [], (string) json_encode( [ 'data' => [ [ 'b64_json' => base64_encode( 'image' ) ] ] ] ) );
			}
		);
		$authentication = Mockery::mock( RequestAuthenticationInterface::class );
		$authentication->shouldReceive( 'authenticateRequest' )->andReturnArg( 0 );

		$model = new AzureAiFoundryImageGenerationModel( $metadata, new ProviderMetadata( 'azure-ai-foundry', 'Azure AI Foundry', ProviderTypeEnum::cloud() ) );
		$model->setConfig( $config );
		$model->setHttpTransporter( $transport );
		$model->setRequestAuthentication( $authentication );
		$model->generateImageResult( $this->prompt() );

		return $sent->getData();
	}

	/** @return list<UserMessage> */
	private function prompt(): array {
		return [ new UserMessage( [ new MessagePart( 'A harbour' ) ] ) ];
	}
}
