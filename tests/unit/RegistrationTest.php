<?php
/**
 * Self-serve registration nonce — lifecycle + REST exposure (SLICE-262-40).
 *
 * @package agentbadge
 */

use Brain\Monkey\Functions;

require_once __DIR__ . '/TestCase.php';
require_once dirname( __DIR__, 2 ) . '/includes/class-agentbadge-registration.php';

/**
 * Agentbadge_Registration — ephemeral nonce window semantics.
 */
final class RegistrationTest extends TestCase {

	/**
	 * Mint stores the nonce with an expiry inside the TTL window.
	 */
	public function test_mint_stores_nonce_with_expiry(): void {
		$captured = null;
		Functions\expect( 'update_option' )
			->once()
			->andReturnUsing(
				function ( $key, $value, $autoload ) use ( &$captured ) {
					$captured = array( $key, $value, $autoload );
					return true;
				}
			);

		$nonce = ( new Agentbadge_Registration() )->mint();

		$this->assertSame( Agentbadge_Registration::OPTION, $captured[0] );
		$this->assertSame( $nonce, $captured[1]['nonce'] );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{48}$/', $nonce );
		$this->assertGreaterThan( time(), $captured[1]['expires'] );
		$this->assertLessThanOrEqual( time() + Agentbadge_Registration::TTL_SECONDS, $captured[1]['expires'] );
		$this->assertFalse( $captured[2] ); // not autoloaded
	}

	/**
	 * Current returns the nonce inside the window, null after expiry.
	 */
	public function test_current_inside_and_outside_window(): void {
		$reg = new Agentbadge_Registration();

		Functions\when( 'get_option' )->justReturn(
			array(
				'nonce'   => 'abc123',
				'expires' => time() + 100,
			)
		);
		$this->assertSame( 'abc123', $reg->current() );

		Functions\when( 'get_option' )->justReturn(
			array(
				'nonce'   => 'abc123',
				'expires' => time() - 1,
			)
		);
		$this->assertNull( $reg->current() );

		Functions\when( 'get_option' )->justReturn( false );
		$this->assertNull( $reg->current() );
	}

	/**
	 * REST handler answers 404 outside the window, the nonce inside.
	 */
	public function test_rest_nonce_window(): void {
		$reg = new Agentbadge_Registration();

		Functions\when( 'get_option' )->justReturn(
			array(
				'nonce'   => 'live-nonce',
				'expires' => time() + 100,
			)
		);
		$this->assertSame( array( 'nonce' => 'live-nonce' ), $reg->rest_nonce() );

		Functions\when( 'get_option' )->justReturn( false );
		$err = $reg->rest_nonce();
		$this->assertInstanceOf( WP_Error::class, $err );
		$this->assertSame( 404, $err->get_error_data()['status'] );
	}

	/**
	 * Clear deletes the option — one-shot semantics.
	 */
	public function test_clear_deletes_option(): void {
		Functions\expect( 'delete_option' )->once()->with( Agentbadge_Registration::OPTION );
		( new Agentbadge_Registration() )->clear();
	}

	/**
	 * REST route registered public-read on the agentbadge namespace.
	 */
	public function test_register_rest_route(): void {
		Functions\expect( 'register_rest_route' )
			->once()
			->with(
				'agentbadge/v1',
				'/nonce',
				\Mockery::on(
					fn( $args ) => 'GET' === $args['methods'] && '__return_true' === $args['permission_callback']
				)
			);
		( new Agentbadge_Registration() )->register_rest_route();
	}
}
