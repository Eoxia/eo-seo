<?php
/**
 * Encryption of the Google secrets kept in the database.
 *
 * @package EoSeo
 */

namespace EoSeo\Google;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts the client secret and the tokens with a key derived from the salts of wp-config.php:
 * a copy of the database alone does not give access to the Google account.
 */
final class Crypto {

	/**
	 * Prefix of an encrypted value.
	 */
	private const PREFIX = 'eoseo1:';

	/**
	 * Encrypts a value.
	 *
	 * @param string $value Clear value.
	 * @return string Encrypted value (empty for an empty value).
	 */
	public static function encrypt( string $value ): string {
		if ( '' === $value ) {
			return '';
		}

		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storage of binary data.
		return self::PREFIX . base64_encode( $nonce . sodium_crypto_secretbox( $value, $nonce, self::key() ) );
	}

	/**
	 * Decrypts a value.
	 *
	 * @param string $value Encrypted value.
	 * @return string Clear value, empty when it cannot be read (salts changed).
	 */
	public static function decrypt( string $value ): string {
		if ( ! str_starts_with( $value, self::PREFIX ) ) {
			return '';
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Storage of binary data.
		$raw = base64_decode( substr( $value, strlen( self::PREFIX ) ), true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}

		$clear = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			self::key()
		);

		return false === $clear ? '' : $clear;
	}

	/**
	 * Key of the site.
	 *
	 * @return string 32 bytes.
	 */
	private static function key(): string {
		return hash( 'sha256', wp_salt( 'auth' ) . '|eo-seo-google', true );
	}
}
