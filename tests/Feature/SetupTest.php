<?php namespace Tests\Feature;

use Hampel\Testing\Concerns\UsesDatabaseTransactions;
use Hampel\TrendingContentApi\Setup;
use Tests\TestCase;
use XF\AddOn\AddOn;
use XF\Entity\AddOn as AddOnEntity;
use XF\Job\FileCleanUp;

/**
 * The job is only ever queued into the framework's fake manager here, never run. Running it
 * against a development checkout is the one thing never to do: see TESTING.md.
 */
class SetupTest extends TestCase
{
	use UsesDatabaseTransactions;

	public function test_post_upgrade_queues_the_file_clean_up(): void
	{
		$this->fakesJobs();

		$stateChanges = [];
		$this->addOnSetup()->postUpgrade(1000011, $stateChanges);

		$this->assertJobQueued(FileCleanUp::class, function (array $job): bool
		{
			$executeData = $job['execute_data'];
			$this->assertIsArray($executeData, 'the queued job carries no execute_data');

			return $executeData['addon_id'] === 'Hampel/TrendingContentApi';
		});
	}

	/**
	 * XenForo leaves the API route cache alone when an add-on is toggled, so the endpoint would go on
	 * answering for a disabled add-on. Toggled through the entity, as the control panel and
	 * xf:addon-disable do, so this also proves XenForo calls the hook. The test ends with the
	 * add-on active and the cache rebuilt, so a cache backend outside the transaction is left as
	 * it was found.
	 */
	public function test_toggling_the_add_on_rebuilds_the_api_route_cache(): void
	{
		$this->fakesJobs();

		$addOn = $this->app()->em()->find(AddOnEntity::class, 'Hampel/TrendingContentApi');
		$this->assertInstanceOf(AddOnEntity::class, $addOn, 'this add-on is not installed on this forum');
		$this->assertTrue($addOn->active, 'this add-on is not active on this forum');

		$addOn->active = false;
		$addOn->save();
		$this->assertArrayNotHasKey('trending-content', $this->apiRoutes(), 'disabling left the route in place');

		$addOn->active = true;
		$addOn->save();
		$this->assertArrayHasKey('trending-content', $this->apiRoutes(), 'enabling did not bring the route back');
	}

	/**
	 * The add-on has no schema, so install, upgrade and uninstall have nothing to do. A step added
	 * later needs an upgrade test of its own, on a throwaway installation.
	 */
	public function test_it_declares_no_version_gated_steps(): void
	{
		$steps = preg_grep('/Step\d+$/', get_class_methods(Setup::class));

		$this->assertSame([], array_values($steps ?: []));
		$this->assertContains('postUpgrade', get_class_methods(Setup::class));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function apiRoutes(): array
	{
		$routes = $this->app()->registry()->get('routesApi');
		$this->assertIsArray($routes);

		return $routes;
	}

	private function addOnSetup(): Setup
	{
		$addOn = $this->app()->addOnManager()->getById('Hampel/TrendingContentApi');
		$this->assertInstanceOf(AddOn::class, $addOn, 'this add-on is not installed on this forum');

		return new Setup($addOn, $this->app());
	}
}
