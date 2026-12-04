<?php
/**
 * Optional machine translation through Google Cloud Translation (v2) or DeepL.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Machine {

	public static function is_configured() {
		return in_array( MLG_Settings::get( 'mt_provider' ), array( 'google', 'deepl' ), true ) && '' !== trim( (string) MLG_Settings::get( 'mt_key' ) );
	}

	/**
	 * Translate a list of strings.
	 *
	 * @param string[] $texts  Plain-text strings.
	 * @param string   $target Target language code.
	 * @return array|WP_Error original => translation.
	 */
	public static function translate( array $texts, $target ) {
		$texts = array_values( array_unique( array_filter( $texts, 'strlen' ) ) );
		if ( ! $texts ) {
			return array();
		}
		if ( ! self::is_configured() ) {
			return new WP_Error( 'mlg_mt_not_configured', __( 'Machine translation is not configured.', 'multilingual' ) );
		}
		$source = MLG_Settings::language( MLG_Settings::default_language() );
		$dest   = MLG_Settings::language( $target );
		if ( ! $source || ! $dest ) {
			return new WP_Error( 'mlg_mt_language', __( 'Unknown language.', 'multilingual' ) );
		}

		$out = array();
		foreach ( array_chunk( $texts, 50 ) as $chunk ) {
			$result = 'deepl' === MLG_Settings::get( 'mt_provider' )
				? self::deepl( $chunk, $source['mt'], $dest['mt'] )
				: self::google( $chunk, $source['mt'], $dest['mt'] );
			if ( is_wp_error( $result ) ) {
				return $out ? $out : $result;
			}
			foreach ( $chunk as $i => $original ) {
				if ( isset( $result[ $i ] ) && '' !== $result[ $i ] ) {
					$out[ $original ] = $result[ $i ];
				}
			}
		}
		return $out;
	}

	private static function google( array $texts, $source, $target ) {
		$response = wp_remote_post(
			'https://translation.googleapis.com/language/translate/v2?key=' . rawurlencode( trim( MLG_Settings::get( 'mt_key' ) ) ),
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode(
					array(
						'q'      => $texts,
						'source' => $source,
						'target' => $target,
						'format' => 'text',
					)
				),
			)
		);
		$data = self::decode( $response );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['data']['translations'] ) ) {
			return new WP_Error( 'mlg_mt_google', isset( $data['error']['message'] ) ? $data['error']['message'] : 'Google Translate error' );
		}
		return array_map(
			function ( $t ) {
				return html_entity_decode( $t['translatedText'], ENT_QUOTES, 'UTF-8' );
			},
			$data['data']['translations']
		);
	}

	private static function deepl( array $texts, $source, $target ) {
		$key    = trim( MLG_Settings::get( 'mt_key' ) );
		$host   = ':fx' === substr( $key, -3 ) ? 'https://api-free.deepl.com' : 'https://api.deepl.com';
		$target = strtoupper( $target );
		$map    = array( 'EN' => 'EN-US', 'PT' => 'PT-PT', 'ZH-CN' => 'ZH-HANS', 'ZH-TW' => 'ZH-HANT' );
		$target = isset( $map[ $target ] ) ? $map[ $target ] : $target;

		$response = wp_remote_post(
			$host . '/v2/translate',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'DeepL-Auth-Key ' . $key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'text'        => $texts,
						'source_lang' => strtoupper( substr( $source, 0, 2 ) ),
						'target_lang' => $target,
					)
				),
			)
		);
		$data = self::decode( $response );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['translations'] ) ) {
			return new WP_Error( 'mlg_mt_deepl', isset( $data['message'] ) ? $data['message'] : 'DeepL error' );
		}
		return wp_list_pluck( $data['translations'], 'text' );
	}

	private static function decode( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code >= 400 ) {
			$msg = 'HTTP ' . $code;
			if ( isset( $data['error']['message'] ) ) {
				$msg .= ': ' . $data['error']['message'];
			} elseif ( isset( $data['message'] ) ) {
				$msg .= ': ' . $data['message'];
			}
			return new WP_Error( 'mlg_mt_http', $msg );
		}
		return is_array( $data ) ? $data : new WP_Error( 'mlg_mt_json', 'Invalid response' );
	}

	/**
	 * Translate and store strings. Returns original => translation for those that succeeded.
	 */
	public static function translate_and_store( array $originals, $lang ) {
		$result = self::translate( $originals, $lang );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		foreach ( $result as $original => $translated ) {
			MLG_DB::save_translation_for_original( $original, $lang, $translated, MLG_DB::STATUS_MACHINE );
		}
		return $result;
	}
}
