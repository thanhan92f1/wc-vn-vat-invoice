<?php
/**
 * REST endpoint listing invoice requests.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Rest;

use InvalidArgumentException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WcVnVatInvoice\Export\Exporter;

/**
 * GET /wp-json/wc-vn-vat-invoice/v1/requests?from=YYYY-MM-DD&to=YYYY-MM-DD
 *
 * Returns the same rows as the CSV export, as JSON. Requires the
 * manage_woocommerce capability (cookie + nonce, application password, ...).
 */
final class RequestsController {

	/** REST namespace. */
	public const NAMESPACE = 'wc-vn-vat-invoice/v1';

	/** Route. */
	public const ROUTE = '/requests';

	/**
	 * Hooks the route registration.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Registers the route.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_items' ),
					'permission_callback' => array( self::class, 'permissions_check' ),
					'args'                => self::args(),
				),
			)
		);
	}

	/**
	 * Query parameters.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function args(): array {
		$date = array(
			'type'              => 'string',
			'format'            => 'date',
			'validate_callback' => static function ( $value ) {
				return is_string( $value ) && Exporter::is_valid_date( $value )
					? true
					: new WP_Error( 'rest_invalid_param', __( 'Use the YYYY-MM-DD format.', 'wc-vn-vat-invoice' ) );
			},
		);

		return array(
			'from'     => array( 'description' => __( 'First order date (inclusive), YYYY-MM-DD.', 'wc-vn-vat-invoice' ) ) + $date + array( 'required' => true ),
			'to'       => array( 'description' => __( 'Last order date (inclusive), YYYY-MM-DD.', 'wc-vn-vat-invoice' ) ) + $date + array( 'required' => true ),
			'status'   => array(
				'description' => __( 'Order statuses (default: processing, completed, on-hold).', 'wc-vn-vat-invoice' ),
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'default'     => array(),
			),
			'page'     => array(
				'type'    => 'integer',
				'default' => 1,
				'minimum' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'default' => 100,
				'minimum' => 1,
				'maximum' => 500,
			),
		);
	}

	/**
	 * Only shop managers and administrators may read invoice requests.
	 *
	 * @return true|WP_Error
	 */
	public static function permissions_check() {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to list VAT invoice requests.', 'wc-vn-vat-invoice' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Lists the requests.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_items( WP_REST_Request $request ) {
		$statuses = $request->get_param( 'status' );
		$statuses = is_array( $statuses ) ? array_values( array_map( 'strval', $statuses ) ) : array();
		$per_page = (int) $request->get_param( 'per_page' );
		$page     = (int) $request->get_param( 'page' );

		try {
			$result = Exporter::query(
				(string) $request->get_param( 'from' ),
				(string) $request->get_param( 'to' ),
				array_map( 'sanitize_key', $statuses ),
				$per_page,
				$page
			);
		} catch ( InvalidArgumentException $e ) {
			return new WP_Error( 'rest_invalid_param', $e->getMessage(), array( 'status' => 400 ) );
		}

		$items = array();
		foreach ( $result['orders'] as $order ) {
			$items[] = Exporter::row( $order );
		}

		$response = new WP_REST_Response( $items );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $result['total'] / max( 1, $per_page ) ) );

		return $response;
	}
}
