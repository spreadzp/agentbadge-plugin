<?php
/**
 * PHPUnit bootstrap — Brain Monkey: WP functions as mockable stubs, no WordPress install needed.
 *
 * @package agentbadge
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';
require_once __DIR__ . '/phpstan-bootstrap.php';

// Minimal WP_Error stub for unit tests (real shape: code/message/data).
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private string $code;
		private string $message;
		private $data;
		public function __construct( string $code = '', string $message = '', $data = null ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_message(): string {
			return $this->message;
		}
		public function get_error_data() {
			return $this->data;
		}
		public function get_error_code(): string {
			return $this->code;
		}
	}
}
