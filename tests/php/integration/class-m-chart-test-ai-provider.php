<?php
/**
 * An AI provider for WordPress' AI client that offers a list of models and never answers
 *
 * Lets a test see which models the plugin lists and which one the client is asked for, without a real provider
 * Only load this on a WordPress that has the AI client (7.0 on), the interfaces it implements come with it
 * The client's registry can't forget a provider, so this one counts as not set up unless a test switches it on
 */

declare( strict_types=1 );

use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\Contracts\ProviderInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;

final class M_Chart_Test_AI_Provider implements ProviderInterface {
	// Whether the provider counts as set up
	public static $configured = false;

	// Whether asking it for its models fails, as a provider that is down would
	public static $broken = false;

	// The IDs of the models the client asked this provider for
	public static $requested = [];

	// The config the client handed over with each of those requests
	public static $configs = [];

	// The IDs of the models the provider offers, every one of models() when null
	public static $offered = null;

	public static function reset(): void {
		self::$configured = false;
		self::$broken     = false;
		self::$requested  = [];
		self::$configs    = [];
		self::$offered    = null;
	}

	public static function metadata(): ProviderMetadata {
		return new ProviderMetadata( 'm-chart-test', 'Test Provider', ProviderTypeEnum::cloud() );
	}

	public static function model( string $modelId, ?ModelConfig $modelConfig = null ): ModelInterface {
		self::$requested[] = $modelId;
		self::$configs[]   = $modelConfig;

		throw new RuntimeException( 'The test provider has no models that answer' );
	}

	public static function availability(): ProviderAvailabilityInterface {
		return new class() implements ProviderAvailabilityInterface {
			public function isConfigured(): bool {
				return M_Chart_Test_AI_Provider::$configured;
			}
		};
	}

	public static function modelMetadataDirectory(): ModelMetadataDirectoryInterface {
		return new class() implements ModelMetadataDirectoryInterface {
			public function listModelMetadata(): array {
				if ( M_Chart_Test_AI_Provider::$broken ) {
					throw new RuntimeException( 'The test provider is down' );
				}

				return M_Chart_Test_AI_Provider::models();
			}

			public function hasModelMetadata( string $modelId ): bool {
				foreach ( $this->listModelMetadata() as $model ) {
					if ( $model->getId() === $modelId ) {
						return true;
					}
				}

				return false;
			}

			public function getModelMetadata( string $modelId ): ModelMetadata {
				foreach ( $this->listModelMetadata() as $model ) {
					if ( $model->getId() === $modelId ) {
						return $model;
					}
				}

				throw new InvalidArgumentException( 'No such model' );
			}
		};
	}

	/**
	 * Two models that can write a description and two that can't, a test can have it offer only some of them
	 *
	 * @return ModelMetadata[]
	 */
	public static function models(): array {
		// Everything the plugin's request asks of a model
		$text = [
			new SupportedOption( OptionEnum::systemInstruction() ),
			new SupportedOption( OptionEnum::maxTokens() ),
			new SupportedOption( OptionEnum::inputModalities(), [ [ ModalityEnum::text() ] ] ),
			new SupportedOption( OptionEnum::outputModalities(), [ [ ModalityEnum::text() ] ] ),
		];

		$models = [
			new ModelMetadata( 'test-large', 'Test Large', [ CapabilityEnum::textGeneration() ], $text ),
			new ModelMetadata( 'test/small:1', 'Test Small', [ CapabilityEnum::textGeneration() ], $text ),
			new ModelMetadata( 'test-image', 'Test Image', [ CapabilityEnum::imageGeneration() ], $text ),
			// Writes text but takes no instructions, which every description request carries
			new ModelMetadata( 'test-bare', 'Test Bare', [ CapabilityEnum::textGeneration() ], array_slice( $text, 1 ) ),
		];

		if ( null === self::$offered ) {
			return $models;
		}

		return array_values( array_filter( $models, static fn( $model ) => in_array( $model->getId(), self::$offered, true ) ) );
	}
}
