<?php
/**
 * Bookings endpoints.
 *
 * WooCommerce Bookings' v1 controller only saves resource_id when creating a
 * booking, and has no batch create/delete. Permissions and the response format
 * come from the parent controller.
 *
 * POST   /wc-bookings-ext/v1/bookings               booking            -> booking
 * POST   /wc-bookings-ext/v1/bookings/batch-create  { bookings: [] }   -> { created: [], errors: [] }
 * POST   /wc-bookings-ext/v1/bookings/batch-update  { ids, status }   -> { updated: [], errors: [] }
 * DELETE /wc-bookings-ext/v1/bookings/batch-delete  { ids: [] }        -> { deleted: [], errors: [] }
 *
 * @package BookingsRestExtensions
 */

defined( 'ABSPATH' ) || exit;

class WCBRE_Bookings_Controller extends WC_Bookings_REST_Booking_Controller {

	/**
	 * Fields accepted when creating a booking.
	 */
	const FIELDS = array( 'product_id', 'start', 'end', 'all_day', 'person_counts', 'resource_id', 'customer_id', 'status' );

	/**
	 * Endpoint namespace.
	 *
	 * @var string
	 */
	protected $namespace = WCBRE_NAMESPACE;

	/**
	 * Register routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/bookings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_item' ),
				'permission_callback' => array( $this, 'create_item_permissions_check' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/bookings/batch-create',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'batch_create' ),
				'permission_callback' => array( $this, 'batch_items_permissions_check' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/bookings/batch-update',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'batch_update' ),
				'permission_callback' => array( $this, 'batch_items_permissions_check' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/bookings/batch-delete',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'batch_delete' ),
				'permission_callback' => array( $this, 'batch_items_permissions_check' ),
			)
		);
	}

	/**
	 * Used by the inherited create_item() (POST /bookings).
	 *
	 * @param WP_REST_Request $request  Request.
	 * @param bool            $creating Unused, always a new booking here.
	 * @return WC_Booking
	 */
	protected function prepare_object_for_database( $request, $creating = false ) {
		return $this->build_booking( $request->get_params() );
	}

	/**
	 * New booking from the request fields. WC_Data::set_props() calls each
	 * setter and skips null values (e.g. a missing resource_id).
	 *
	 * @param array $data Booking fields.
	 * @return WC_Booking
	 */
	private function build_booking( array $data ) {
		$booking = new WC_Booking();
		$booking->set_props( array_intersect_key( $data, array_flip( self::FIELDS ) ) );
		return $booking;
	}

	/**
	 * POST /bookings/batch-create
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public function batch_create( $request ) {
		$created = array();
		$errors  = array();

		foreach ( (array) $request['bookings'] as $index => $data ) {
			try {
				$booking = $this->build_booking( (array) $data );
				$booking->save();
				$created[] = $this->prepare_object_for_response( $booking, $request )->get_data();
			} catch ( Exception $e ) {
				$errors[] = array(
					'index'   => $index,
					'message' => $e->getMessage(),
				);
			}
		}

		return array(
			'created' => $created,
			'errors'  => $errors,
		);
	}

	/**
	 * POST /bookings/batch-update — changes the status of one or more bookings.
	 *
	 * Body: { "ids": [1, 2] | 1, "status": "cancelled" }
	 *
	 * set_status() + save() runs Bookings' own status transition: the
	 * woocommerce_booking_{status} hooks fire and cancelled bookings stop
	 * counting against product and resource availability.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public function batch_update( $request ) {
		$updated = array();
		$errors  = array();

		foreach ( (array) $request['ids'] as $id ) {
			$booking = $this->get_object( (int) $id ); // false when the id is not a booking.

			if ( ! $booking ) {
				$errors[] = array(
					'id'      => $id,
					'message' => 'Booking not found.',
				);
				continue;
			}

			try {
				$booking->set_status( $request['status'] );
				$booking->save();
				$updated[] = $this->prepare_object_for_response( $booking, $request )->get_data();
			} catch ( Exception $e ) {
				$errors[] = array(
					'id'      => $id,
					'message' => $e->getMessage(),
				);
			}
		}

		return array(
			'updated' => $updated,
			'errors'  => $errors,
		);
	}

	/**
	 * DELETE /bookings/batch-delete — permanent delete.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public function batch_delete( $request ) {
		$deleted = array();
		$errors  = array();

		foreach ( (array) $request['ids'] as $id ) {
			$booking = $this->get_object( (int) $id ); // false when the id is not a booking.

			if ( ! $booking ) {
				$errors[] = array(
					'id'      => $id,
					'message' => 'Booking not found.',
				);
				continue;
			}

			$data = $this->prepare_object_for_response( $booking, $request )->get_data();
			$booking->delete( true );
			$deleted[] = $data;
		}

		return array(
			'deleted' => $deleted,
			'errors'  => $errors,
		);
	}
}
