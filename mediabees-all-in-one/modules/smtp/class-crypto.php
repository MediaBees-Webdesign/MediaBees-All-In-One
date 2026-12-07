<?php
/**
 * Verschlüsselung des SMTP-Passworts (libsodium, in PHP und WordPress enthalten).
 *
 * Der Schlüssel wird aus den WordPress-Salts (wp-config.php) abgeleitet und nie gespeichert.
 * Werden die Salts geändert, lässt sich das Passwort nicht mehr entschlüsseln und muss
 * neu eingegeben werden – das ist gewollt.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Smtp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verschlüsselung.
 */
final class Crypto {

	/**
	 * Präfix des gespeicherten Formats.
	 */
	private const PREFIX = 'v1:';

	/**
	 * Schlüssel aus den Salts.
	 */
	private static function key(): string {
		return sodium_crypto_generichash( 'mbaio-smtp|' . wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * Verschlüsselt einen Text.
	 *
	 * @param string $plain Klartext.
	 */
	public static function encrypt( string $plain ): string {
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plain, $nonce, self::key() );
		return self::PREFIX . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Speicherformat.
	}

	/**
	 * Entschlüsselt einen gespeicherten Wert.
	 *
	 * @param string $stored Gespeicherter Wert.
	 * @return string|null Klartext oder null, wenn ungültig/nicht entschlüsselbar.
	 */
	public static function decrypt( string $stored ): ?string {
		if ( 0 !== strpos( $stored, self::PREFIX ) ) {
			return null;
		}
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Speicherformat.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		try {
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, self::key() );
		} catch ( \Throwable $e ) {
			return null;
		}
		return false === $plain ? null : $plain;
	}
}
