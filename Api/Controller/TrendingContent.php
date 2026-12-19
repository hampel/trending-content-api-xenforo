<?php namespace Hampel\TrendingContentApi\Api\Controller;

use XF\Api\Controller\AbstractController;
use XF\Entity\TrendingResult;
use XF\Mvc\Entity\Entity;
use XF\Mvc\ParameterBag;
use XF\Mvc\Reply\AbstractReply;
use XF\Mvc\Reply\Exception;
use XF\Repository\ActivityLogRepository;
use XF\Repository\TrendingContentRepository;

/**
 * @api-group Trending content
 */
class TrendingContent extends AbstractController
{
    const DEFAULT_LIMIT = 20;

    /**
     * @param string $action
     *
     * @return void
     */
    protected function preDispatchController($action, ParameterBag $params)
    {
        $this->assertApiScopeByRequestMethod('hampel_trending_content');
    }

    /**
     * @api-desc Gets the forum's trending content, most trending first. This always respects the
     *     viewing user's permissions, even if the API is set to bypass permissions.
     *
     * @api-in str $content_type Limits the results to one content type, such as thread. All types if omitted.
     * @api-in int $content_container_id Limits the results to one container, such as a forum's node ID for threads. Requires content_type.
     * @api-in str $order hot or top. The forum's default if omitted.
     * @api-in int $duration Days of activity to count, from 1 to 365. The forum's default if omitted.
     * @api-in int $limit The most results to return, from 1 to 200. 20 if omitted.
     *
     * @api-out array $results Each has type, id and result: the content type, its ID and the content itself
     * @api-out str $order The order used
     * @api-out int $duration The duration used
     * @api-out int|null $result_date When the ranking was computed; null if the forum has none yet
     *
     * @api-error invalid_parameter A parameter's value is not one the forum accepts.
     */
    public function actionGet(): AbstractReply
    {
        $trendingRepo = $this->getTrendingContentRepo();

        $contentTypes = $trendingRepo->getSupportedContentTypes();
        $contentType = $this->filterString('content_type', '');
        if ($contentType !== '' && !in_array($contentType, $contentTypes, true))
        {
            throw $this->invalidParameter('content_type', implode(', ', $contentTypes));
        }

        $containerId = $this->filterInteger('content_container_id', 0, 0, 4294967295);
        if ($containerId && $contentType === '')
        {
            // a container ID means nothing without the type of content it contains
            throw $this->invalidParameter('content_type', implode(', ', $contentTypes));
        }

        $orders = $trendingRepo->getResultOrders();
        $order = $this->filterString('order', $this->getDefaultOrder($orders));
        if (!in_array($order, $orders, true))
        {
            throw $this->invalidParameter('order', implode(', ', $orders));
        }

        $duration = $this->filterInteger(
            'duration',
            $this->getDefaultDuration(),
            1,
            ActivityLogRepository::MAX_RETENTION_DAYS
        );
        $limit = $this->filterInteger('limit', self::DEFAULT_LIMIT, 1, TrendingResult::MAX_RESULTS);

        $trendingResult = $trendingRepo->getResult($order, $duration, $contentType, $containerId);

        return $this->apiResult([
            'results' => $trendingResult ? $this->getResults($trendingResult, $limit) : [],
            'order' => $order,
            'duration' => $duration,
            'result_date' => $trendingResult ? $trendingResult->result_date : null,
        ]);
    }

    /**
     * The limit is applied after the permission filter. Given to getContent() it would be applied
     * before, so content the visitor cannot view would use up places and shorten the list.
     *
     * @return list<array<string, mixed>> each with type, id and result
     */
    protected function getResults(TrendingResult $trendingResult, int $limit): array
    {
        $results = [];

        /** @var Entity $content */
        foreach ($trendingResult->getContent('simple')->slice(0, $limit) AS $content)
        {
            $results[] = [
                'type' => $content->getEntityContentType(),
                'id' => $content->getEntityId(),
                'result' => $this->getContentResult($content),
            ];
        }

        return $results;
    }

    /**
     * An add-on may register content that trends and has no API representation. It is null here,
     * as it is in XenForo's own search results.
     *
     * @return mixed
     */
    protected function getContentResult(Entity $content)
    {
        try
        {
            return $content->toApiResult();
        }
        catch (\LogicException $e)
        {
            return null;
        }
    }

    protected function filterString(string $parameter, string $default): string
    {
        $value = $this->filter($parameter, 'str');

        return $value !== '' ? $value : $default;
    }

    /**
     * Read as a string so that a value which is not a number is refused, not read as 0.
     *
     * @throws Exception
     */
    protected function filterInteger(string $parameter, int $default, int $min, int $max): int
    {
        $value = $this->filterString($parameter, '');
        if ($value === '')
        {
            return $default;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $min, 'max_range' => $max],
        ]);
        if ($integer === false)
        {
            throw $this->invalidParameter($parameter, "{$min} - {$max}");
        }

        return $integer;
    }

    protected function invalidParameter(string $parameter, string $expected): Exception
    {
        $params = ['parameter' => $parameter, 'expected' => $expected];

        return $this->exception($this->apiError(
            \XF::phrase('hampel_trendingcontentapi_invalid_parameter', $params),
            'invalid_parameter',
            $params
        ));
    }

    /**
     * @param list<string> $orders
     */
    protected function getDefaultOrder(array $orders): string
    {
        $order = $this->options()->hampelTrendingContentApiOrder;

        return in_array($order, $orders, true) ? $order : TrendingResult::ORDER_HOT;
    }

    protected function getDefaultDuration(): int
    {
        $duration = $this->options()->hampelTrendingContentApiDuration ?? 7;

        return max(1, min($duration, ActivityLogRepository::MAX_RETENTION_DAYS));
    }

    protected function getTrendingContentRepo(): TrendingContentRepository
    {
        return $this->repository(TrendingContentRepository::class);
    }
}
