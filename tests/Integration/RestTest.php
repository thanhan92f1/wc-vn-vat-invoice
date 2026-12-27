<?php
/**
 * Tests for the REST endpoint.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Tests\Integration;

use WP_REST_Request;
use WP_REST_Response;
use WcVnVatInvoice\OrderStore;

/**
 * GET /wc-vn-vat-invoice/v1/requests.
 */
final class RestTest extends TestCase {

	private const ROUTE = '/wc-vn-vat-invoice/v1/requests';

	public function set_up(): void {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		update_option( 'timezone_string', 'Asia/Ho_Chi_Minh' );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		parent::tear_down();
	}

	/**
	 * Dispatches a GET request.
	 *
	 * @param array<string, mixed> $params Query parameters.
	 */
	private function get( array $params ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', self::ROUTE );
		$request->set_query_params( $params );

		return rest_get_server()->dispatch( $request );
	}

	public function test_route_is_registered(): void {
		$this->assertArrayHasKey( self::ROUTE, rest_get_server()->get_routes() );
	}

	public function test_anonymous_requests_are_refused(): void {
		$response = $this->get(
			array(
				'from' => '2026-03-01',
				'to'   => '2026-03-31',
			)
		);
		$this->assertSame( 401, $response->get_status() );
	}

	public function test_customers_are_refused(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$response = $this->get(
			array(
				'from' => '2026-03-01',
				'to'   => '2026-03-31',
			)
		);
		$this->assertSame( 403, $response->get_status() );
	}

	public function test_shop_managers_get_the_requests(): void {
		$order = $this->create_order();
		$order->set_date_created( '2026-03-10 09:00:00' );
		OrderStore::set( $order, $this->details() );
		$order->save();
		$other = $this->create_order();
		$other->set_date_created( '2026-03-10 09:30:00' );
		$other->save();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$response = $this->get(
			array(
				'from' => '2026-03-01',
				'to'   => '2026-03-31',
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertCount( 1, $data );
		$this->assertSame( $order->get_id(), $data[0]['order_id'] );
		$this->assertSame( '0100112437', $data[0]['tax_code'] );
		$this->assertSame( 'ketoan@example.com', $data[0]['email'] );
		$headers = $response->get_headers();
		$this->assertSame( '1', $headers['X-WP-Total'] );
		$this->assertSame( '1', $headers['X-WP-TotalPages'] );
	}

	public function test_status_and_paging_parameters(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array( '10:00:00', '11:00:00', '12:00:00' ) as $time ) {
			$order = $this->create_order( 'completed' );
			$order->set_date_created( '2026-03-10 ' . $time );
			OrderStore::set( $order, $this->details() );
			$order->save();
		}

		$response = $this->get(
			array(
				'from'     => '2026-03-10',
				'to'       => '2026-03-10',
				'status'   => array( 'completed' ),
				'per_page' => 2,
				'page'     => 2,
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1, $response->get_data() );
		$this->assertSame( '3', $response->get_headers()['X-WP-Total'] );
		$this->assertSame( '2', $response->get_headers()['X-WP-TotalPages'] );

		$none = $this->get(
			array(
				'from'   => '2026-03-10',
				'to'     => '2026-03-10',
				'status' => array( 'on-hold' ),
			)
		);
		$this->assertSame( array(), $none->get_data() );
	}

	public function test_invalid_parameters_are_rejected(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertSame( 400, $this->get( array( 'from' => '2026-03-01' ) )->get_status() );
		$this->assertSame(
			400,
			$this->get(
				array(
					'from' => '2026-13-01',
					'to'   => '2026-03-31',
				)
			)->get_status()
		);
		$this->assertSame(
			400,
			$this->get(
				array(
					'from' => '2026-03-31',
					'to'   => '2026-03-01',
				)
			)->get_status()
		);
	}
}
