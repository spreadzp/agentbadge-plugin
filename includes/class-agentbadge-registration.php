<?php
/**
 * Self-serve registration nonce (SLICE-262-40, server SLICE-262-38).
 *
 * A plugin with no site_key proves installation control by exposing a
 * one-time nonce over REST (`agentbadge/v1/nonce`); the server probes
 * the domain and, on match, mints/rotates a trial key. The endpoint is
 * PUBLIC by design — so the nonce is ephemeral: minted only when the
 * admin clicks "Connect automatically", valid for TTL seconds, then
 * cleared. Outside the window the route answers 404, shrinking the
 * hijack window (an attacker reading a live nonce could register the
 * domain themselves) to minutes per explicit admin action.
 *
 * @package agentbadge
 */

/**
 * Registration nonce lifecycle + REST exposure.
 */
class Agentbadge_Registration {

	public const OPTION      = 'agentbadge_reg_nonce';
	public const TTL_SECONDS = 600; // 10 minutes — one admin click window.
	public const ROUTE       = '/agentbadge/v1/nonce';

	/**
	 * Mint a fresh nonce and open the exposure window.
	 *
	 * @return string nonce plaintext (32 base64url chars).
	 */
	public function mint(): string {
		$nonce = bin2hex( random_bytes( 24 ) ); // 48 hex chars — fits the server regex, no base64 lint noise.
		update_option(
			self::OPTION,
			array(
				'nonce'   => $nonce,
				'expires' => time() + self::TTL_SECONDS,
			),
			false
		);
		return $nonce;
	}

	/**
	 * Currently exposed nonce, or null outside the window.
	 *
	 * @return string|null
	 */
	public function current(): ?string {
		$row = get_option( self::OPTION, null );
		if ( ! is_array( $row ) || empty( $row['nonce'] ) || empty( $row['expires'] ) ) {
			return null;
		}
		if ( time() >= (int) $row['expires'] ) {
			return null;
		}
		return (string) $row['nonce'];
	}

	/**
	 * Close the window — called after a registration attempt finishes
	 * (success or failure): the nonce is one-shot either way.
	 *
	 * @return void
	 */
	public function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * REST handler — answers the live nonce or 404 outside the window.
	 *
	 * @return array|\WP_Error
	 */
	public function rest_nonce() {
		$nonce = $this->current();
		if ( null === $nonce ) {
			return new WP_Error(
				'agentbadge_nonce_inactive',
				'No registration in progress.',
				array( 'status' => 404 )
			);
		}
		return array( 'nonce' => $nonce );
	}

	/**
	 * Register the REST route — public read, it IS the proof surface.
	 *
	 * @return void
	 */
	public function register_rest_route(): void {
		register_rest_route(
			'agentbadge/v1',
			'/nonce',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_nonce' ),
				'permission_callback' => '__return_true',
			)
		);
		// SLICE-262-41 — the browser-bridge onboard page (served by the
		// cloud) reads this endpoint cross-origin: the admin's browser is
		// the only probe position anti-bot never blocks. ACAO is pinned to
		// the cloud origin, not *, because the live nonce IS the proof
		// secret — a wildcard would let any open tab piggyback the window.
		add_filter( 'rest_post_dispatch', array( $this, 'cors_headers' ), 10, 3 );
	}

	/**
	 * Pin CORS on the nonce route to the cloud origin.
	 *
	 * @param mixed            $response Response.
	 * @param mixed            $server   Server.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function cors_headers( $response, $server, $request ) {
		if ( is_object( $request ) && method_exists( $request, 'get_route' )
			&& 0 === strpos( $request->get_route(), '/agentbadge/v1/nonce' )
			&& is_object( $response ) && method_exists( $response, 'header' ) ) {
			$base   = wp_parse_url( ( new Agentbadge_Cloud() )->base_url(), PHP_URL_HOST );
			$origin = $base ? 'https://' . $base : 'https://agentbadge.xyz';
			$response->header( 'Access-Control-Allow-Origin', $origin );
			$response->header( 'Access-Control-Allow-Methods', 'GET, OPTIONS' );
			$response->header( 'Access-Control-Allow-Headers', 'Content-Type' );
			$response->header( 'Vary', 'Origin' );
		}
		return $response;
	}
}
