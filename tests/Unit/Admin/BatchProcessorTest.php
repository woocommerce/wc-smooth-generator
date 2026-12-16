<?php
/**
 * Tests for the admin background job processor.
 *
 * @package WC\SmoothGenerator\Tests\Admin
 */

namespace WC\SmoothGenerator\Tests\Admin;

use WC\SmoothGenerator\Admin\BatchProcessor;
use WC\SmoothGenerator\Admin\Settings;
use WC\SmoothGenerator\Generator\Product;
use WP_UnitTestCase;

/**
 * BatchProcessor test case.
 */
class BatchProcessorTest extends WP_UnitTestCase {

	/**
	 * Remove the job left by a test.
	 */
	public function tearDown(): void {
		BatchProcessor::delete_current_job();
		parent::tearDown();
	}

	/**
	 * Test that a job ends after a few batches in a row generate nothing, instead of retrying forever.
	 */
	public function test_job_ends_after_batches_that_generate_nothing() {
		// Orders can't be generated without products.
		BatchProcessor::create_new_job( 'orders', 5 );

		$processor = new BatchProcessor();

		for ( $batch = 1; $batch < BatchProcessor::MAX_EMPTY_BATCHES; $batch++ ) {
			$processor->process_batch( $processor->get_next_batch_to_process( 5 ) );
			$this->assertSame( 5, $processor->get_total_pending_count(), "Pending after empty batch {$batch}" );
		}

		$processor->process_batch( $processor->get_next_batch_to_process( 5 ) );

		$this->assertSame( 0, $processor->get_total_pending_count() );
		$this->assertSame( 0, BatchProcessor::get_current_job()->processed );
	}

	/**
	 * Test that a batch that creates something resets the count of empty batches in a row.
	 */
	public function test_batch_with_results_resets_the_empty_batch_count() {
		BatchProcessor::create_new_job( 'orders', 5 );

		$processor = new BatchProcessor();
		$processor->process_batch( $processor->get_next_batch_to_process( 1 ) );

		$product = Product::generate( true, array( 'type' => 'simple' ) );
		$processor->process_batch( $processor->get_next_batch_to_process( 1 ) );

		$product->set_status( 'draft' );
		$product->save();
		for ( $batch = 1; $batch < BatchProcessor::MAX_EMPTY_BATCHES; $batch++ ) {
			$processor->process_batch( $processor->get_next_batch_to_process( 1 ) );
		}

		$this->assertSame( 4, $processor->get_total_pending_count() );
		$this->assertSame( 1, BatchProcessor::get_current_job()->processed );
	}

	/**
	 * Test that the admin screen gets the final count of a job that stopped early, after the job itself is gone.
	 */
	public function test_heartbeat_reports_the_final_count_of_a_stopped_job() {
		BatchProcessor::create_new_job( 'orders', 5 );

		$processor = new BatchProcessor();
		for ( $batch = 1; $batch <= BatchProcessor::MAX_EMPTY_BATCHES; $batch++ ) {
			$processor->process_batch( $processor->get_next_batch_to_process( 5 ) );
		}

		// The batch processing controller removes a job once nothing is pending.
		BatchProcessor::delete_current_job();

		$response = Settings::receive_heartbeat( array(), array( 'smoothgenerator' => 'check_async_job_progress' ), 'tools_page_smoothgenerator' );

		$this->assertSame( 'complete', $response['smoothgenerator_async_job_progress'] );
		$this->assertSame( 5, $response['smoothgenerator_async_job_result']->amount );
		$this->assertSame( 0, $response['smoothgenerator_async_job_result']->processed );
	}
}
