<?php namespace Tests;

use Hampel\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
	/** Four levels up, because the add-on id carries a vendor. No trailing slash. */
	protected $rootDir = '../../../..';

	/**
	 * Only this add-on, so that no other add-on's vendored PHPUnit reaches XenForo's class loader.
	 */
	protected $addonsToLoad = ['Hampel/TrendingContentApi'];
}
