<?php
/**
 * Plugin admin settings
 *
 * @package SmoothGenerator\Admin\Classes
 */

namespace WC\SmoothGenerator\Admin;

/**
 *  Initializes and manages the settings screen.
 */
class Settings {

	const DEFAULT_NUM_PRODUCTS  = 10;
	const DEFAULT_NUM_ORDERS    = 10;
	const DEFAULT_NUM_BOOKINGS  = 10;
	const DEFAULT_NUM_CUSTOMERS = 10;
	const DEFAULT_NUM_COUPONS   = 10;
	const DEFAULT_COUPON_MIN    = 5;
	const DEFAULT_COUPON_MAX    = 100;
	const DEFAULT_NUM_TERMS     = 10;

	/**
	 *  Set up hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ) );
		add_filter( 'heartbeat_received', array( __CLASS__, 'receive_heartbeat' ), 10, 3 );
	}

	/**
	 * Register the admin menu and screen.
	 */
	public static function register_admin_menu() {
		$hook = add_management_page(
			'WooCommerce Smooth Generator',
			'Smooth Generator',
			'install_plugins',
			'smoothgenerator',
			array( __CLASS__, 'render_admin_page' )
		);

		add_action( "load-$hook", array( __CLASS__, 'process_page_submit' ) );
	}

	/**
	 * Render the admin page.
	 */
	public static function render_admin_page() {
		$current_job = self::get_current_job();

		$cancel_button_atts = ! $current_job instanceof AsyncJob ? array( 'disabled' => true ) : array();

		?>
		<h1>WooCommerce Smooth Generator</h1>
		<p class="description">
			Generate randomized WooCommerce data for testing.
		</p>

		<?php echo self::while_you_wait(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

		<?php if ( $current_job instanceof AsyncJob ) : ?>
			<div id="smoothgenerator-progress">
				<label for="smoothgenerator-progress-bar" style="display: block;">
					<?php
					printf(
						'Generating %s %s&hellip;',
						number_format_i18n( $current_job->amount ),
						esc_html( $current_job->generator_slug )
					);
					?>
				</label>
				<progress
					id="smoothgenerator-progress-bar"
					max="<?php echo esc_attr( $current_job->amount ); ?>"
					value="<?php echo $current_job->processed ? esc_attr( $current_job->processed ) : ''; ?>"
					style="width: 560px;"
				>
					<?php
					printf(
						'%d out of %d',
						esc_html( $current_job->processed ),
						esc_html( $current_job->amount ),
					);
					?>
				</progress>
			</div>
		<?php elseif ( filter_input( INPUT_POST, 'cancel_job' ) ) : ?>
			<div class="notice notice-error inline-notice is-dismissible" style="margin-left: 0;">
				<p>Current job canceled.</p>
			</div>
		<?php endif; ?>

		<form method="post">
			<?php wp_nonce_field( 'generate', 'smoothgenerator_nonce' ); ?>
			<?php
			$disabled = $current_job instanceof AsyncJob;

			self::render_products_section( $disabled );
			self::render_orders_section( $disabled );
			self::render_bookings_section( $disabled );
			self::render_customers_section( $disabled );
			self::render_coupons_section( $disabled );
			self::render_terms_section( $disabled );
			?>

			<h2>Advanced Options</h2>
			<p>
				<label>
					<input
						type="checkbox"
						id="use_date_range"
						name="use_date_range"
						<?php disabled( $current_job instanceof AsyncJob ); ?>
					/>
					Specify date range for generation
				</label>
			</p>
			<div id="date_range_inputs" style="display: none;">
				<p>
					<label for="generate_start_date_input">Start date</label>
					<input
						id="generate_start_date_input"
						type="date"
						name="start_date"
						value="<?php echo esc_attr( date( 'Y-m-d' ) ); ?>"
						<?php disabled( $current_job instanceof AsyncJob ); ?>
					/>
					<label for="generate_end_date_input">End date</label>
					<input
						id="generate_end_date_input"
						type="date"
						name="end_date"
						value="<?php echo esc_attr( date( 'Y-m-d' ) ); ?>"
						<?php disabled( $current_job instanceof AsyncJob ); ?>
					/>
				</p>
			</div>

			<?php
			submit_button(
				'Cancel current job',
				'secondary',
				'cancel_job',
				true,
				$cancel_button_atts
			);
			?>
		</form>
		<?php

		self::heartbeat_script();
		self::date_range_toggle_script();
	}

	/**
	 * Script to toggle date range inputs visibility.
	 *
	 * @return void
	 */
	protected static function date_range_toggle_script() {
		?>
		<script>
			( function( $ ) {
				$( '#use_date_range' ).on( 'change', function() {
					$( '#date_range_inputs' ).toggle( this.checked );
				} );
			} )( jQuery );
		</script>
		<?php
	}

	/**
	 * Script to interact with heartbeat and run the progress bar.
	 *
	 * @return void
	 */
	protected static function heartbeat_script() {
		?>
		<script>
			( function( $ ) {
				const $document = $( document );
				const $progress = $( '#smoothgenerator-progress-bar' );
				const $controls = $( '[id^="generate_"], .smoothgenerator-control, #use_date_range, #date_range_inputs input' );
				const $cancel   = $( '#cancel_job' );

				$document.on( 'ready', function () {
					wp.heartbeat.disableSuspend();
					wp.heartbeat.interval( 'fast' );
					wp.heartbeat.connectNow();
				} );

				$document.on( 'heartbeat-send', function ( event, data ) {
					data.smoothgenerator = 'check_async_job_progress';
				} );

				$document.on( 'heartbeat-tick', function ( event, data ) {
					// Heartbeat and other admin-ajax calls don't trigger wp-cron, so we have to do it manually.
					$.ajax( {
						url: data.smoothgenerator_ping_cron,
						method: 'get',
						timeout: 5000,
						dataType: 'html'
					} );

					if ( 'object' === typeof data.smoothgenerator_async_job_progress ) {
						const value = parseInt( data.smoothgenerator_async_job_progress.processed );
						if ( value > 0 ) {
							$progress.prop( 'value', value );
						}
					} else if ( 'complete' === data.smoothgenerator_async_job_progress && $progress.is( ':visible' ) ) {
						$progress.prop( 'value', $progress.prop( 'max' ) );
						$progress.parent().append( '✅' );
						$progress.siblings( 'label' ).first().append( ' Done!' );
						$controls.add( $cancel ).prop( 'disabled', function ( i, val ) {
							return ! val;
						} );
						$document.off( 'heartbeat-send' );
						$document.off( 'heartbeat-tick' );
					}
				} );
			} )( jQuery );
		</script>
	<?php
	}

	/**
	 * Callback to send data for updating the progress bar.
	 *
	 * @param array  $response  The data that will be sent back to heartbeat.
	 * @param array  $data      The incoming data from heartbeat.
	 * @param string $screen_id The ID of the current WP Admin screen.
	 *
	 * @return array
	 */
	public static function receive_heartbeat( array $response, array $data, $screen_id ) {
		if ( 'tools_page_smoothgenerator' !== $screen_id || empty( $data['smoothgenerator'] ) ) {
			return $response;
		}

		$current_job = self::get_current_job();

		if ( $current_job instanceof AsyncJob ) {
			$response['smoothgenerator_async_job_progress'] = $current_job;
			$response['smoothgenerator_ping_cron']          = site_url( 'wp-cron.php' );
		} else {
			$response['smoothgenerator_async_job_progress'] = 'complete';
		}

		return $response;
	}

	/**
	 * Generator slugs that can be started from the admin screen, in display order.
	 */
	const GENERATORS = array( 'products', 'orders', 'bookings', 'customers', 'coupons', 'terms' );

	/**
	 * Process the generation.
	 */
	public static function process_page_submit() {
		if ( ! empty( $_POST['cancel_job'] ) ) {
			check_admin_referer( 'generate', 'smoothgenerator_nonce' );
			BatchProcessor::delete_current_job();
			return;
		}

		foreach ( self::GENERATORS as $slug ) {
			if ( empty( $_POST[ "generate_{$slug}" ] ) || empty( $_POST[ "num_{$slug}_to_generate" ] ) ) {
				continue;
			}

			check_admin_referer( 'generate', 'smoothgenerator_nonce' );

			$num_to_generate = absint( $_POST[ "num_{$slug}_to_generate" ] );
			$args            = array_merge( self::get_date_range_args(), self::get_generator_args( $slug ) );

			BatchProcessor::create_new_job( $slug, $num_to_generate, $args );
			return;
		}
	}

	/**
	 * Get the shared date range args from the submitted form, if the date range is enabled.
	 *
	 * @return array
	 */
	protected static function get_date_range_args() {
		$args = array();

		// Nonce is verified in process_page_submit() before this is used.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( ! empty( $_POST['use_date_range'] ) ) {
			$args['date-start'] = sanitize_text_field( wp_unslash( $_POST['start_date'] ?? '' ) );
			$args['date-end']   = sanitize_text_field( wp_unslash( $_POST['end_date'] ?? '' ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return $args;
	}

	/**
	 * Get the generator-specific args from the submitted form.
	 *
	 * @param string $slug The generator slug.
	 *
	 * @return array
	 */
	protected static function get_generator_args( string $slug ) {
		$method = "get_{$slug}_args";

		return method_exists( __CLASS__, $method ) ? self::$method() : array();
	}

	/**
	 * Products: render the form section.
	 *
	 * @param bool $disabled Whether a job is running and the controls should be disabled.
	 */
	protected static function render_products_section( bool $disabled ) {
		?>
		<h2>Generate products</h2>
		<p>
			<label for="generate_products_input" class="screen-reader-text">Number of products to generate</label>
			<input
				id="generate_products_input"
				type="number"
				name="num_products_to_generate"
				value="<?php echo esc_attr( self::DEFAULT_NUM_PRODUCTS ); ?>"
				min="1"
				<?php disabled( $disabled ); ?>
			/>
			<?php self::generate_button( 'generate_products', $disabled ); ?>
		</p>
		<p>
			<label for="products_type">Product type</label>
			<select
				id="products_type"
				name="products_type"
				class="smoothgenerator-control"
				<?php disabled( $disabled ); ?>
			>
				<option value="">Mixed</option>
				<?php foreach ( self::get_product_type_options() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<input
				id="products_use_existing_terms"
				type="checkbox"
				name="products_use_existing_terms"
				value="1"
				class="smoothgenerator-control"
				<?php disabled( $disabled ); ?>
			/>
			<label for="products_use_existing_terms">Only use existing categories and tags</label>
		</p>
		<?php
	}

	/**
	 * Products: get args from the submitted form.
	 *
	 * @return array
	 */
	protected static function get_products_args() {
		$args = array();

		// Nonce is verified in process_page_submit() before this is used.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$type = sanitize_key( wp_unslash( $_POST['products_type'] ?? '' ) );
		if ( array_key_exists( $type, self::get_product_type_options() ) ) {
			$args['type'] = $type;
		}

		if ( ! empty( $_POST['products_use_existing_terms'] ) ) {
			$args['use-existing-terms'] = true;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return $args;
	}

	/**
	 * Products: the product types that can be selected in the current environment.
	 *
	 * Mirrors the allowed list in Generator\Product::get_product_type().
	 *
	 * @return array Product type slug => label.
	 */
	private static function get_product_type_options() {
		$options = array(
			'simple'   => 'Simple',
			'variable' => 'Variable',
		);

		if ( \WC\SmoothGenerator\Generator\Booking::is_bookings_active() ) {
			$options['booking'] = 'Booking';
		}

		if ( \WC\SmoothGenerator\Generator\Booking::is_bookings_experimental_active() ) {
			$options['bookable-service'] = 'Bookable service';
			$options['bookable-event']   = 'Bookable event';
		}

		return $options;
	}

	/**
	 * Orders: render the form section.
	 *
	 * @param bool $disabled Whether a job is running and the controls should be disabled.
	 */
	protected static function render_orders_section( bool $disabled ) {
		?>
		<h2>Generate orders</h2>
		<p>
			<label for="generate_orders_input" class="screen-reader-text">Number of orders to generate</label>
			<input
				id="generate_orders_input"
				type="number"
				name="num_orders_to_generate"
				value="<?php echo esc_attr( self::DEFAULT_NUM_ORDERS ); ?>"
				min="1"
				<?php disabled( $disabled ); ?>
			/>
			<?php self::generate_button( 'generate_orders', $disabled ); ?>
		</p>
		<p>
			<label for="orders_status">Order status</label>
			<select
				id="orders_status"
				name="orders_status"
				class="smoothgenerator-control"
				<?php disabled( $disabled ); ?>
			>
				<option value="">Mixed</option>
				<?php foreach ( self::get_order_status_options() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="orders_coupon_ratio">Orders with coupons (%)</label>
			<input
				id="orders_coupon_ratio"
				type="number"
				name="orders_coupon_ratio"
				value="0"
				min="0"
				max="100"
				step="1"
				class="small-text smoothgenerator-control"
				<?php disabled( $disabled ); ?>
			/>
		</p>
		<p>
			<label for="orders_refund_ratio">Completed orders to refund (%)</label>
			<input
				id="orders_refund_ratio"
				type="number"
				name="orders_refund_ratio"
				value="0"
				min="0"
				max="100"
				step="1"
				class="small-text smoothgenerator-control"
				<?php disabled( $disabled ); ?>
			/>
			<span class="description">Exact when the order status is Completed. With Mixed, each completed order is refunded at roughly this rate.</span>
		</p>
		<p>
			<input
				id="orders_skip_order_attribution"
				type="checkbox"
				name="orders_skip_order_attribution"
				value="1"
				class="smoothgenerator-control"
				<?php disabled( $disabled ); ?>
			/>
			<label for="orders_skip_order_attribution">Skip order attribution data</label>
		</p>
		<?php
	}

	/**
	 * Orders: get args from the submitted form.
	 *
	 * @return array
	 */
	protected static function get_orders_args() {
		$args = array();

		// Nonce is verified in process_page_submit() before this is used.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$status = sanitize_key( wp_unslash( $_POST['orders_status'] ?? '' ) );
		if ( array_key_exists( $status, self::get_order_status_options() ) && wc_is_order_status( 'wc-' . $status ) ) {
			$args['status'] = $status;
		}

		$coupon_ratio = self::percent_to_ratio( sanitize_text_field( wp_unslash( $_POST['orders_coupon_ratio'] ?? '' ) ) );
		if ( $coupon_ratio > 0 ) {
			$args['coupon-ratio'] = $coupon_ratio;
		}

		$refund_ratio = self::percent_to_ratio( sanitize_text_field( wp_unslash( $_POST['orders_refund_ratio'] ?? '' ) ) );
		if ( $refund_ratio > 0 ) {
			$args['refund-ratio'] = $refund_ratio;
		}

		if ( ! empty( $_POST['orders_skip_order_attribution'] ) ) {
			$args['skip-order-attribution'] = true;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return $args;
	}

	/**
	 * Orders: the order statuses that can be selected, matching the CLI's --status options.
	 *
	 * @return array Order status slug (without the wc- prefix) => label.
	 */
	private static function get_order_status_options() {
		return array(
			'completed'  => 'Completed',
			'processing' => 'Processing',
			'on-hold'    => 'On hold',
			'failed'     => 'Failed',
		);
	}

	/**
	 * Orders: convert a submitted 0-100 percentage into a 0.0-1.0 ratio, clamping out-of-range values.
	 *
	 * @param string $percent The submitted percentage.
	 *
	 * @return float
	 */
	private static function percent_to_ratio( string $percent ) {
		$percent = is_numeric( $percent ) ? (float) $percent : 0.0;
		$percent = max( 0.0, min( 100.0, $percent ) );

		return round( $percent / 100, 2 );
	}

	/**
	 * Bookings: render the form section.
	 *
	 * @param bool $disabled Whether a job is running and the controls should be disabled.
	 */
	protected static function render_bookings_section( bool $disabled ) {
		?>
		<h2>Generate bookings</h2>
		<?php if ( \WC\SmoothGenerator\Generator\Booking::is_bookings_active() ) : ?>
		<p>
			<label for="generate_bookings_input" class="screen-reader-text">Number of bookings to generate</label>
			<input
				id="generate_bookings_input"
				type="number"
				name="num_bookings_to_generate"
				value="<?php echo esc_attr( self::DEFAULT_NUM_BOOKINGS ); ?>"
				min="1"
				<?php disabled( $disabled ); ?>
			/>
			<?php self::generate_button( 'generate_bookings', $disabled ); ?>
		</p>
		<p>
			<label for="bookings_status_input">Status</label>
			<select
				id="bookings_status_input"
				name="bookings_status"
				class="smoothgenerator-control"
				<?php disabled( $disabled ); ?>
			>
				<option value="">Mixed</option>
				<?php foreach ( self::get_booking_status_options() as $status_slug => $status_label ) : ?>
					<option value="<?php echo esc_attr( $status_slug ); ?>"><?php echo esc_html( $status_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label for="bookings_product_id_input">Bookable product</label>
			<select
				id="bookings_product_id_input"
				name="bookings_product_id"
				class="smoothgenerator-control"
				<?php disabled( $disabled ); ?>
			>
				<option value="0">Any</option>
				<?php foreach ( self::get_bookable_product_options() as $product_id => $product_name ) : ?>
					<option value="<?php echo esc_attr( $product_id ); ?>"><?php echo esc_html( $product_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="bookings_no_orders_input">
				<input
					id="bookings_no_orders_input"
					type="checkbox"
					name="bookings_no_orders"
					value="1"
					class="smoothgenerator-control"
					<?php disabled( $disabled ); ?>
				/>
				Don't create orders for these bookings
			</label>
		</p>
		<?php else : ?>
		<p class="description" style="color: #d63638;">
			WooCommerce Bookings extension is not active. Install and activate it to generate bookings.
		</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Bookings: get args from the submitted form.
	 *
	 * @return array
	 */
	protected static function get_bookings_args() {
		$args = array();

		// Nonce is verified in process_page_submit() before this is used.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$status     = sanitize_text_field( wp_unslash( $_POST['bookings_status'] ?? '' ) );
		$product_id = absint( wp_unslash( $_POST['bookings_product_id'] ?? 0 ) );
		$no_orders  = ! empty( $_POST['bookings_no_orders'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( array_key_exists( $status, self::get_booking_status_options() ) ) {
			$args['status'] = $status;
		}

		if ( $product_id && self::is_bookable_product( $product_id ) ) {
			$args['product-id'] = $product_id;
		}

		if ( $no_orders ) {
			$args['with-orders'] = false;
		}

		return $args;
	}

	/**
	 * Bookings: the statuses that can be chosen, matching the CLI's --status options.
	 *
	 * @return array Status slug => label.
	 */
	private static function get_booking_status_options() {
		return array(
			'unpaid'               => 'Unpaid',
			'pending-confirmation' => 'Pending confirmation',
			'confirmed'            => 'Confirmed',
			'paid'                 => 'Paid',
			'cancelled'            => 'Cancelled',
			'complete'             => 'Complete',
		);
	}

	/**
	 * Bookings: the published bookable products, using the same query as the Booking generator.
	 *
	 * @return array Product ID => product name.
	 */
	private static function get_bookable_product_options() {
		$product_ids = wc_get_products(
			array(
				'type'    => 'booking',
				'status'  => 'publish',
				'limit'   => -1,
				'orderby' => 'title',
				'order'   => 'ASC',
				'return'  => 'ids',
			)
		);

		$options = array();
		foreach ( $product_ids as $product_id ) {
			$options[ $product_id ] = sprintf( '%s (#%d)', get_the_title( $product_id ), $product_id );
		}

		return $options;
	}

	/**
	 * Bookings: check that a product ID is a published bookable product.
	 *
	 * @param int $product_id The product ID.
	 *
	 * @return bool
	 */
	private static function is_bookable_product( int $product_id ) {
		$product = wc_get_product( $product_id );

		return $product && $product->is_type( 'booking' ) && 'publish' === $product->get_status();
	}

	/**
	 * Customers: render the form section.
	 *
	 * @param bool $disabled Whether a job is running and the controls should be disabled.
	 */
	protected static function render_customers_section( bool $disabled ) {
		$countries = self::get_customer_countries();
		?>
		<h2>Generate customers</h2>
		<p>
			<label for="generate_customers_input" class="screen-reader-text">Number of customers to generate</label>
			<input
				id="generate_customers_input"
				type="number"
				name="num_customers_to_generate"
				value="<?php echo esc_attr( self::DEFAULT_NUM_CUSTOMERS ); ?>"
				min="1"
				<?php disabled( $disabled ); ?>
			/>
			<?php self::generate_button( 'generate_customers', $disabled ); ?>
		</p>
		<p>
			<label for="customers_country">Country</label>
			<select
				id="customers_country"
				name="customers_country"
				class="smoothgenerator-control"
				<?php disabled( $disabled ); ?>
			>
				<option value="">Any (from selling locations)</option>
				<?php foreach ( $countries as $code => $name ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<label for="customers_type">Type</label>
			<select
				id="customers_type"
				name="customers_type"
				class="smoothgenerator-control"
				<?php disabled( $disabled ); ?>
			>
				<option value="">Mixed (70% person, 30% company)</option>
				<option value="person">Person</option>
				<option value="company">Company</option>
			</select>
		</p>
		<?php
	}

	/**
	 * Customers: get args from the submitted form.
	 *
	 * @return array
	 */
	protected static function get_customers_args() {
		$args = array();

		// Nonce is verified in process_page_submit() before this is used.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$country = strtoupper( sanitize_text_field( wp_unslash( $_POST['customers_country'] ?? '' ) ) );
		$type    = sanitize_text_field( wp_unslash( $_POST['customers_type'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// Only pass a country that is one of the store's selling locations; anything else falls back to "Any".
		if ( '' !== $country && array_key_exists( $country, self::get_customer_countries() ) ) {
			$args['country'] = $country;
		}

		if ( in_array( $type, array( 'person', 'company' ), true ) ) {
			$args['type'] = $type;
		}

		return $args;
	}

	/**
	 * Customers: get the countries the store sells to, keyed by ISO 3166-1 alpha-2 code.
	 *
	 * @return array
	 */
	private static function get_customer_countries() {
		if ( ! function_exists( 'WC' ) || ! WC()->countries ) {
			return array();
		}

		return (array) WC()->countries->get_allowed_countries();
	}

	/**
	 * Coupons: render the form section.
	 *
	 * @param bool $disabled Whether a job is running and the controls should be disabled.
	 */
	protected static function render_coupons_section( bool $disabled ) {
		?>
		<h2>Generate coupons</h2>
		<p>
			<label for="generate_coupons_input" class="screen-reader-text">Number of coupons to generate</label>
			<input
				id="generate_coupons_input"
				type="number"
				name="num_coupons_to_generate"
				value="<?php echo esc_attr( self::DEFAULT_NUM_COUPONS ); ?>"
				min="1"
				<?php disabled( $disabled ); ?>
			/>
			<?php self::generate_button( 'generate_coupons', $disabled ); ?>
		</p>
		<p>
			<label for="coupons_min">Minimum discount</label>
			<input
				id="coupons_min"
				type="number"
				name="coupons_min"
				class="small-text smoothgenerator-control"
				value="<?php echo esc_attr( self::DEFAULT_COUPON_MIN ); ?>"
				min="1"
				<?php disabled( $disabled ); ?>
			/>
			<label for="coupons_max">Maximum discount</label>
			<input
				id="coupons_max"
				type="number"
				name="coupons_max"
				class="small-text smoothgenerator-control"
				value="<?php echo esc_attr( self::DEFAULT_COUPON_MAX ); ?>"
				min="1"
				<?php disabled( $disabled ); ?>
			/>
			<label for="coupons_discount_type">Discount type</label>
			<select
				id="coupons_discount_type"
				name="coupons_discount_type"
				class="smoothgenerator-control"
				<?php disabled( $disabled ); ?>
			>
				<option value="fixed_cart">Fixed cart</option>
				<option value="percent">Percentage</option>
			</select>
		</p>
		<p class="description">If the minimum is greater than the maximum, the two values are swapped.</p>
		<?php
	}

	/**
	 * Coupons: get args from the submitted form.
	 *
	 * @return array
	 */
	protected static function get_coupons_args() {
		// Nonce is verified in process_page_submit() before this is used.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$min           = absint( wp_unslash( $_POST['coupons_min'] ?? self::DEFAULT_COUPON_MIN ) );
		$max           = absint( wp_unslash( $_POST['coupons_max'] ?? self::DEFAULT_COUPON_MAX ) );
		$discount_type = sanitize_text_field( wp_unslash( $_POST['coupons_discount_type'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// The generator requires positive integers.
		$min = max( 1, $min );
		$max = max( 1, $max );

		// The generator rejects min > max, so swap them rather than failing the whole job.
		if ( $min > $max ) {
			list( $min, $max ) = array( $max, $min );
		}

		$args = array(
			'min' => $min,
			'max' => $max,
		);

		// Fixed cart is the generator's default, so only pass the type when it differs.
		if ( 'percent' === $discount_type ) {
			$args['discount_type'] = 'percent';
		}

		return $args;
	}

	/**
	 * Terms: render the form section.
	 *
	 * @param bool $disabled Whether a job is running and the controls should be disabled.
	 */
	protected static function render_terms_section( bool $disabled ) {
		$parent_dropdown = wp_dropdown_categories(
			array(
				'taxonomy'          => 'product_cat',
				'hide_empty'        => false,
				'hierarchical'      => true,
				'orderby'           => 'name',
				'show_option_none'  => 'None',
				'option_none_value' => 0,
				'name'              => 'terms_parent',
				'id'                => 'terms_parent',
				'class'             => 'smoothgenerator-control',
				'echo'              => false,
			)
		);

		if ( $disabled && $parent_dropdown ) {
			$parent_dropdown = preg_replace( '/<select /', '<select disabled="disabled" ', $parent_dropdown, 1 );
		}
		?>
		<h2>Generate categories and tags</h2>
		<p>
			<label for="terms_taxonomy">Taxonomy</label>
			<select
				id="terms_taxonomy"
				name="terms_taxonomy"
				class="smoothgenerator-control"
				<?php disabled( $disabled ); ?>
			>
				<option value="product_cat">Categories</option>
				<option value="product_tag">Tags</option>
			</select>
		</p>
		<p>
			<label for="generate_terms_input" class="screen-reader-text">Number of terms to generate</label>
			<input
				id="generate_terms_input"
				type="number"
				name="num_terms_to_generate"
				value="<?php echo esc_attr( self::DEFAULT_NUM_TERMS ); ?>"
				min="1"
				<?php disabled( $disabled ); ?>
			/>
			<?php self::generate_button( 'generate_terms', $disabled ); ?>
		</p>
		<div id="terms_category_options">
			<p>
				<label for="terms_max_depth">Max depth</label>
				<select
					id="terms_max_depth"
					name="terms_max_depth"
					class="smoothgenerator-control"
					<?php disabled( $disabled ); ?>
				>
					<?php for ( $depth = 1; $depth <= 5; $depth++ ) : ?>
						<option value="<?php echo esc_attr( $depth ); ?>"><?php echo esc_html( $depth ); ?></option>
					<?php endfor; ?>
				</select>
				<label for="terms_parent">Parent category</label>
				<?php
				// Markup is built and escaped by wp_dropdown_categories().
				echo $parent_dropdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</p>
			<p class="description">Max depth is ignored when a parent category is selected; all new categories are created directly under it.</p>
		</div>
		<script>
			( function( $ ) {
				$( '#terms_taxonomy' ).on( 'change', function() {
					$( '#terms_category_options' ).toggle( 'product_cat' === this.value );
				} ).trigger( 'change' );
			} )( jQuery );
		</script>
		<?php
	}

	/**
	 * Terms: get args from the submitted form.
	 *
	 * @return array
	 */
	protected static function get_terms_args() {
		// Nonce is verified in process_page_submit() before this is used.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$taxonomy  = sanitize_text_field( wp_unslash( $_POST['terms_taxonomy'] ?? '' ) );
		$max_depth = absint( wp_unslash( $_POST['terms_max_depth'] ?? 1 ) );
		$parent    = absint( wp_unslash( $_POST['terms_parent'] ?? 0 ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 'product_tag' === $taxonomy ) {
			// Max depth and parent only apply to hierarchical taxonomies.
			return array( 'taxonomy' => 'product_tag' );
		}

		$args = array(
			'taxonomy'  => 'product_cat',
			'max-depth' => min( 5, max( 1, $max_depth ) ),
		);

		if ( $parent && term_exists( $parent, 'product_cat' ) ) {
			$args['parent'] = $parent;
		}

		return $args;
	}

	/**
	 * Render a "Generate" submit button.
	 *
	 * @param string $name     The button name, e.g. generate_products.
	 * @param bool   $disabled Whether the button should be disabled.
	 */
	protected static function generate_button( string $name, bool $disabled ) {
		submit_button(
			'Generate',
			'primary',
			$name,
			false,
			$disabled ? array( 'disabled' => true ) : array()
		);
	}

	/**
	 * Get the state of the current background job.
	 *
	 * @return AsyncJob|null
	 */
	protected static function get_current_job() {
		return BatchProcessor::get_current_job();
	}

	/**
	 * Render some entertainment while waiting for the generator to finish.
	 *
	 * @return string
	 */
	protected static function while_you_wait() {
		$current_job = self::get_current_job();
		$content     = '';

		if ( filter_input( INPUT_POST, 'smoothgenerator_nonce' ) || $current_job instanceof AsyncJob ) {
			if ( filter_input( INPUT_POST, 'cancel_job' ) ) {
				$embed = 'NF9Y3GVuPfY';
			} else {
				$videos    = array(
					'4TYv2PhG89A',
					'6Whgn_iE5uc',
					'h_D3VFfhvs4',
					'QcjAXI4jANw',
				);
				$next_wait = filter_input( INPUT_COOKIE, 'smoothgenerator_next_wait' );
				if ( ! isset( $videos[ $next_wait ] ) ) {
					$next_wait = 0;
				}
				$embed = $videos[ $next_wait ];
				$next_wait ++;
				setcookie(
					'smoothgenerator_next_wait',
					$next_wait,
					array(
						'expires'  => time() + WEEK_IN_SECONDS,
						'path'     => ADMIN_COOKIE_PATH,
						'domain'   => COOKIE_DOMAIN,
						'secure'   => is_ssl(),
						'samesite' => 'strict',
					)
				);
			}

			$content = <<<"EMBED"
<h2>While you wait...</h2>
<div class="wp-block-embed__wrapper" style="margin: 2em 0;"><iframe width="560" height="315" src="https://www.youtube.com/embed/$embed?autoplay=1&fs=0&iv_load_policy=3&showinfo=0&rel=0&cc_load_policy=0&start=0&end=0" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen>></iframe></div>
EMBED;
		}

		return $content;
	}
}
