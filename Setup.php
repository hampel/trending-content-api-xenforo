<?php namespace Hampel\TrendingContentApi;

use XF\AddOn\AbstractSetup;
use XF\Repository\RouteRepository;

class Setup extends AbstractSetup
{
    /**
     * @param array<string, mixed> $stepParams
     *
     * @return null no step to run, rather than a step that did nothing
     */
    public function install(array $stepParams = [])
    {
        return null;
    }

    /**
     * @param array<string, mixed> $stepParams
     *
     * @return null
     */
    public function upgrade(array $stepParams = [])
    {
        return null;
    }

    /**
     * @param int $previousVersion
     * @param array<string, mixed> $stateChanges
     *
     * @return void
     */
    public function postUpgrade($previousVersion, array &$stateChanges)
    {
        $this->enqueuePostUpgradeCleanUp();
    }

    /**
     * XenForo rebuilds only the public and admin route caches when an add-on is enabled or
     * disabled, so without this a disabled add-on would go on answering the API.
     *
     * @param bool $newActive
     * @param array<mixed> $jobList
     *
     * @return void
     */
    public function onActiveChange($newActive, array &$jobList)
    {
        /** @var RouteRepository $routeRepo */
        $routeRepo = $this->app->repository(RouteRepository::class);
        $routeRepo->rebuildRouteCache('api');
    }

    /**
     * @param array<string, mixed> $stepParams
     *
     * @return null
     */
    public function uninstall(array $stepParams = [])
    {
        return null;
    }
}
