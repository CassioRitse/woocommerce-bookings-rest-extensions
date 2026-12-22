<?php
/**
 * Bookable resources endpoints.
 *
 * WooCommerce Bookings' v1 resources controller cannot create or update
 * resources. Permissions and the response format come from the parent controller.
 *
 * POST /wc-bookings-ext/v1/resources/batch-create  { resources: [{ name, qty, availability }] }      -> { created: [], errors: [] }
 * POST /wc-bookings-ext/v1/resources/batch-update  { resources: [{ id, name?, qty?, availability? }] } -> { updated: [], errors: [] }
 *
 * "availability" is stored as sent, in the same format wp-admin saves, and
 * replaces the resource's rules:
 * [{ "type": "custom", "bookable": "yes", "priority": 10, "from": "2027-05-22", "to": "2027-05-22" }]
 *
 * @package BookingsRestExtensions
 */

defined( 'ABSPATH' ) || exit;

class WCBRE_Resources_Controller extends WC_Bookings_REST_Resources_Controller {

	/**
	 * Fields accepted when saving a resource.
	 */
	const FIELDS = array( 'name', 'qty', 'availability' );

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
			'/resources/batch-create',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'batch_create' ),
				'permission_callback' => array( $this, 'batch_items_permissions_check' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/resources/batch-update',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'batch_update' ),
				'permission_callback' => array( $this, 'batch_items_permissions_check' ),
			)
		);
	}

	/**
	 * POST /resources/batch-create
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public function batch_create( $request ) {
		$created = array();
		$errors  = array();

		foreach ( (array) $request['resources'] as $index => $data ) {
			try {
				$created[] = $this->save_resource( new WC_Product_Booking_Resource(), (array) $data, $request );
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
	 * POST /resources/batch-update
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public function batch_update( $request ) {
		$updated = array();
		$errors  = array();

		foreach ( (array) $request['resources'] as $index => $data ) {
			$data     = (array) $data;
			$resource = $this->get_object( (int) ( $data['id'] ?? 0 ) ); // false when the id is not a resource.

			// Without this, save() on an unknown id would create a new resource instead.
			if ( ! $resource ) {
				$errors[] = array(
					'index'   => $index,
					'id'      => $data['id'] ?? null,
					'message' => 'Resource not found.',
				);
				continue;
			}

			try {
				$updated[] = $this->save_resource( $resource, $data, $request );
			} catch ( Exception $e ) {
				$errors[] = array(
					'index'   => $index,
					'id'      => $data['id'],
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
	 * Applies the fields, saves and returns the resource as the official API does.
	 *
	 * @param WC_Product_Booking_Resource $resource Resource.
	 * @param array                       $data     Fields.
	 * @param WP_REST_Request             $request  Request.
	 * @return array
	 */
	private function save_resource( $resource, array $data, $request ) {
		$resource->set_props( array_intersect_key( $data, array_flip( self::FIELDS ) ) );
		$resource->save();
		return $this->prepare_object_for_response( $resource, $request )->get_data();
	}
}
