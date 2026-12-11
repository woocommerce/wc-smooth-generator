<?php
/**
 * Tests for the admin background job processor.
 *
 * @package WC\SmoothGenerator\Tests\Admin
 */

namespace WC\SmoothGenerator\Tests\Admin;

use WC\SmoothGenerator\Admin\BatchProcessor;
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
	 * Test that a job ends when a batch generates nothing, instead of retrying the same batch forever.
	 */
	public function test_job_ends_when_a_batch_generates_nothing() {
		// Orders can't be generated without products.
		BatchProcessor::create_new_job( 'orders', 5 );

		$processor = new BatchProcessor();
		$processor->process_batch( $processor->get_next_batch_to_process( 5 ) );

		$this->assertSame( 0, $processor->get_total_pending_count() );
		$this->assertSame( 0, BatchProcessor::get_current_job()->processed );
	}
}
