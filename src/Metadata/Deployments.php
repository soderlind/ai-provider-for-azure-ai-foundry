<?php
/**
 * The deployments of an Azure AI Foundry resource.
 *
 * They are saved as one comma-separated setting, in order: the first deployment
 * of each type is the default. A deployment whose name says nothing about its
 * model is saved as "name=model", e.g. "gpt-4.1, pictures=gpt-image-2.6-flare".
 */

namespace AzureAiFoundry\Metadata;

use AzureAiFoundry\Settings\SettingsManager;

final class Deployments {

	/** Oldest API version that lists deployments. Newer ones answer 404. */
	private const LIST_API_VERSION = '2022-12-01';

	/**
	 * Read the setting.
	 *
	 * @return array<string, string> Model by deployment name.
	 */
	public static function parse( string $setting ): array {
		$deployments = [];
		foreach ( explode( ',', $setting ) as $entry ) {
			[ $name, $model ] = array_map( 'trim', explode( '=', $entry, 2 ) ) + [ 1 => '' ];
			if ( '' !== $name ) {
				$deployments[ $name ] ??= '' === $model ? $name : $model;
			}
		}
		return $deployments;
	}

	/**
	 * Write the setting.
	 *
	 * @param array<string, string> $deployments Model by deployment name.
	 */
	public static function format( array $deployments ): string {
		$entries = [];
		foreach ( $deployments as $name => $model ) {
			$entries[] = (string) $name === $model ? $model : "$name=$model";
		}
		return implode( ', ', $entries );
	}

	/**
	 * The saved deployments.
	 *
	 * @return array<string, string> Model by deployment name.
	 */
	public static function configured(): array {
		return self::parse( SettingsManager::instance()->get_model_name() );
	}

	/** The model behind a saved deployment, or the name itself when it isn't saved. */
	public static function model_of( string $name ): string {
		return self::configured()[ $name ] ?? $name;
	}

	/**
	 * What a model is used for, judged by its name.
	 *
	 * Azure reports no capabilities for image and speech models, and reports
	 * chat for some models that don't answer on the Chat Completions API.
	 *
	 * @return 'text'|'image'|'embedding'|'tts'|null Null when the plugin can't use it.
	 */
	public static function type_of( string $model ): ?string {
		$model = strtolower( $model );
		return match ( true ) {
			(bool) preg_match( '/^(gpt-image|dall-e)/', $model )      => 'image',
			str_starts_with( $model, 'text-embedding' )               => 'embedding',
			(bool) preg_match( '/^tts|-tts$/', $model )               => 'tts',
			// Video, audio and transcription, and models that only answer on the Responses or Completions API.
			(bool) preg_match( '/^(sora|whisper|codex|gpt-audio|gpt-live|computer-use|davinci|babbage)|realtime|transcribe|-codex|-pro$|-instruct$|deep-research/', $model ) => null,
			default                                                   => 'text',
		};
	}

	/** Whether a text model reasons before it answers, and so rejects settings such as temperature. */
	public static function reasons( string $model ): bool {
		return (bool) preg_match( '/^(gpt-([5-9]|\d\d)|gpt-chat|o\d)/', strtolower( $model ) );
	}

	/**
	 * Deployments with their types, for the settings page.
	 *
	 * @param array<string, string> $deployments Model by deployment name.
	 * @return list<array{name: string, model: string, type: ?string}>
	 */
	public static function describe( array $deployments ): array {
		$described = [];
		foreach ( $deployments as $name => $model ) {
			$described[] = [ 'name' => (string) $name, 'model' => $model, 'type' => self::type_of( $model ) ];
		}
		return $described;
	}

	/**
	 * Ask Azure which deployments the resource has.
	 *
	 * @param string $endpoint The resource or project URL.
	 * @param string $api_key  The API key.
	 * @return array{usable: array<string, string>, skipped: list<string>}|null Null when Azure doesn't give a list.
	 */
	public static function fetch( string $endpoint, string $api_key ): ?array {
		$parsed   = wp_parse_url( $endpoint );
		$response = wp_remote_get(
			( $parsed['scheme'] ?? 'https' ) . '://' . ( $parsed['host'] ?? '' ) . '/openai/deployments?api-version=' . self::LIST_API_VERSION,
			[
				'headers' => [ 'api-key' => $api_key ],
				'timeout' => 15,
			]
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body['data'] ?? null ) ) {
			return null;
		}

		$usable  = [];
		$skipped = [];
		foreach ( $body['data'] as $item ) {
			$name  = sanitize_text_field( (string) ( $item['id'] ?? '' ) );
			$model = sanitize_text_field( (string) ( $item['model'] ?? '' ) );
			if ( '' === $name || '' === $model ) {
				continue;
			}
			// Azure reports "failed" for a deployment whose model is retired.
			if ( 'succeeded' === ( $item['status'] ?? '' ) && null !== self::type_of( $model ) ) {
				$usable[ $name ] = $model;
			} else {
				$skipped[] = $name;
			}
		}
		return [ 'usable' => $usable, 'skipped' => $skipped ];
	}

	/**
	 * Put deployments in order: the saved ones first, as they were, then new ones with the newest full-size model first.
	 *
	 * @param array<string, string> $deployments Model by deployment name.
	 * @param array<string, string> $saved       The saved deployments.
	 * @return array<string, string>
	 */
	public static function order( array $deployments, array $saved ): array {
		$kept = array_intersect_key( $saved, $deployments );
		$new  = array_diff_key( $deployments, $saved );
		$rank = static function ( string $model ): array {
			$model = strtolower( $model );
			preg_match( '/\d+(?:\.\d+)?/', $model, $version );
			return [
				str_contains( $model, 'latest' ) ? 1 : 0,
				-1 * (float) ( $version[0] ?? 0 ),
				preg_match( '/mini|nano|luna|small|ada/', $model ) ? 1 : 0,
				$model,
			];
		};
		uasort( $new, static fn( string $a, string $b ): int => $rank( $a ) <=> $rank( $b ) );
		return array_replace( $kept, array_intersect_key( $deployments, $kept ) ) + $new;
	}
}
