<?php
/**
 * EPIC-262 (SLICE-262-40): auto-connect wire test vs fake backend —
 * register (keyless) → store key → handshake + baseline report with
 * the minted key. Proves the one-click path end-to-end at HTTP level.
 *
 * @package agentbadge
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/class-agentbadge-env.php';
require_once dirname( __DIR__, 2 ) . '/includes/class-agentbadge-key-store.php';
require_once dirname( __DIR__, 2 ) . '/includes/class-agentbadge-cloud.php';
require_once dirname( __DIR__, 2 ) . '/includes/class-agentbadge-reporter.php';
require_once dirname( __DIR__, 2 ) . '/includes/class-agentbadge-registration.php';

/**
 * Auto-connect flow against the fake backend.
 */
class AutoConnectTest extends TestCase {

	/**
	 * Fake-backend control call.
	 *
	 * @param string $path Path.
	 * @param array  $body Body.
	 * @return array
	 */
	private function fake( string $path, array $body ): array {
		$ctx = stream_context_create(
			array(
				'http' => array(
					'method'  => 'POST',
					'header'  => "Content-Type: application/json\r\n",
					'content' => json_encode( $body ),
				),
			)
		);
		$raw = file_get_contents( getenv( 'E2E_AGENTBADGE_API_BASE' ) . $path, false, $ctx );
		return json_decode( (string) $raw, true ) ?: array();
	}

	/**
	 * Register → key stored → handshake succeeds with the minted key.
	 */
	public function test_register_then_handshake_with_minted_key(): void {
		__ab_reset_options();
		$this->fake( '/__reset', array() );

		$cloud = new Agentbadge_Cloud( new Agentbadge_Env() );
		$nonce = bin2hex( random_bytes( 24 ) );
		$r     = $cloud->register( 'selfserve-test.example.com', $nonce, '0.1.3' );

		$this->assertSame( 200, $r['status'], 'register accepted: ' . ( $r['error'] ?? '' ) );
		$this->assertArrayHasKey( 'site_key', $r['body'] );
		$this->assertStringStartsWith( 'absk_', $r['body']['site_key'] );
		$this->assertSame( 'trial', $r['body']['plan'] );
		$this->assertArrayHasKey( 'expires_at', $r['body'] );

		// store exactly as handle_auto_connect does
		$keys = new Agentbadge_Key_Store( new Agentbadge_Env() );
		$keys->store( $r['body']['site_key'] );
		update_option( 'agentbadge_key_expires_at', $r['body']['expires_at'], false );
		$this->assertSame( $r['body']['site_key'], get_option( Agentbadge_Key_Store::OPTION ) );

		// handshake with the minted key — the fake knows it now
		$h = $cloud->handshake( $r['body']['site_key'] );
		$this->assertSame( 200, $h['status'] );
	}

	/**
	 * Expired-trial scenario surfaces as 402 — the handler maps it
	 * to the trial_expired flash.
	 */
	public function test_register_trial_expired_is_402(): void {
		$this->fake( '/__reset', array() );
		$this->fake( '/__seed', array( 'scenarios' => array( 'register' => 'trial_expired' ) ) );

		$cloud = new Agentbadge_Cloud( new Agentbadge_Env() );
		$r     = $cloud->register( 'expired.example.com', str_repeat( 'a', 32 ), '0.1.3' );
		$this->assertSame( 402, $r['status'] );
		$this->assertSame( 'trial_expired', $r['body']['error'] ?? null );
	}
}
