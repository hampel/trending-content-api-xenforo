<?php namespace Tests\Feature;

use Hampel\Testing\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;
use XF\Api\ErrorMessage;
use XF\Api\Result\EntityResult;
use XF\Entity\Thread;
use XF\Entity\TrendingResult;
use XF\Entity\User;
use XF\Job\TrendingResult as TrendingResultJob;
use XF\Mvc\Reply\AbstractReply;
use XF\Mvc\Reply\Error;

/**
 * The stored results are written here rather than computed, so that a test decides the ranking.
 * test_a_result_computed_by_xenforo_is_returned() is the one that runs XenForo's own computation.
 */
class TrendingContentTest extends TestCase
{
	use UsesDatabaseTransactions;

	private const SCOPE = 'hampel_trending_content:read';

	protected function setUp(): void
	{
		parent::setUp();

		$this->fakesJobs();
		// not emptyTable(), which is a TRUNCATE and would commit the test's transaction
		$this->app()->db()->delete('xf_trending_result', '1 = 1');
		$this->setOptions([
			'activityLogLength' => 30,
			'hampelTrendingContentApiOrder' => 'hot',
			'hampelTrendingContentApiDuration' => 7,
		]);
	}

	public function test_it_returns_threads_in_ranked_order_as_the_api_returns_a_thread(): void
	{
		[$first, $second] = $this->threads(2);
		$this->storeResult([$second, $first], ['content_type' => 'thread']);
		$this->actingAsGuestWhoCanView([$first->node_id]);

		$response = $this->get(['content_type' => 'thread']);

		$this->assertSame([$second->thread_id, $first->thread_id], array_column($response['results'], 'id'));
		$this->assertSame(['type', 'id', 'result'], array_keys($response['results'][0]));
		$this->assertSame('thread', $response['results'][0]['type']);

		$result = $response['results'][0]['result'];
		$this->assertInstanceOf(EntityResult::class, $result);
		$thread = (array) $result->render();
		$this->assertSame($second->title, $thread['title']);
		foreach (['thread_id', 'view_url', 'username', 'reply_count', 'last_post_date'] AS $field)
		{
			$this->assertArrayHasKey($field, $thread);
		}
	}

	public function test_it_reports_what_it_used_and_when_the_ranking_was_computed(): void
	{
		$result = $this->storeResult([], []);
		$this->actingAsGuestWhoCanView([]);

		$this->assertSame(
			['results' => [], 'order' => 'hot', 'duration' => 7, 'result_date' => $result->result_date],
			$this->get()
		);
	}

	public function test_the_defaults_are_the_options(): void
	{
		$this->setOptions([
			'hampelTrendingContentApiOrder' => 'top',
			'hampelTrendingContentApiDuration' => 30,
		]);
		$this->actingAsGuestWhoCanView([]);

		$response = $this->get();

		$this->assertSame('top', $response['order']);
		$this->assertSame(30, $response['duration']);
	}

	public function test_the_request_overrides_the_options_and_selects_the_result(): void
	{
		[$thread] = $this->threads(1);
		$this->storeResult([$thread], [
			'order' => 'top',
			'duration' => 3,
			'content_type' => 'thread',
			'content_container_id' => $thread->node_id,
		]);
		$this->actingAsGuestWhoCanView([$thread->node_id]);

		$input = [
			'order' => 'top',
			'duration' => '3',
			'content_type' => 'thread',
			'content_container_id' => (string) $thread->node_id,
		];

		$this->assertCount(1, $this->get($input)['results']);
		$this->assertCount(0, $this->get(['content_container_id' => '0'] + $input)['results']);
	}

	/**
	 * The private thread ranks first, so a limit applied before the permission filter would
	 * return nothing at all.
	 */
	public function test_content_the_visitor_cannot_view_is_left_out_and_takes_no_place(): void
	{
		[$private] = $this->threads(1);
		[$public, $alsoPublic] = $this->threads(2);
		$this->storeResult([$private, $public, $alsoPublic], ['content_type' => 'thread']);
		$this->actingAsGuestWhoCanView([$public->node_id]);

		$response = $this->get(['content_type' => 'thread', 'limit' => '1']);

		$this->assertSame([$public->thread_id], array_column($response['results'], 'id'));
	}

	/** Null tells a caller to ask again, where an empty list with a date means nothing trends. */
	public function test_with_no_result_yet_it_answers_empty_and_queues_the_computation(): void
	{
		$this->actingAsGuestWhoCanView([]);

		$response = $this->get(['content_type' => 'thread']);

		$this->assertSame([], $response['results']);
		$this->assertNull($response['result_date']);
		$this->assertJobQueued(TrendingResultJob::class);
	}

	public function test_with_the_activity_log_off_it_answers_empty(): void
	{
		$this->setOptions(['activityLogLength' => 0]);
		$this->actingAsGuestWhoCanView([]);

		$response = $this->get();

		$this->assertSame([], $response['results']);
		$this->assertNull($response['result_date']);
	}

	public function test_a_result_computed_by_xenforo_is_returned(): void
	{
		[$thread] = $this->threads(1);
		$this->app()->db()->insert('xf_content_activity_log', [
			'log_date' => gmdate('Y-m-d', \XF::$time),
			'content_type' => 'thread',
			'content_id' => $thread->thread_id,
			'content_date' => $thread->post_date,
			'content_container_id' => $thread->node_id,
			'view_count' => 1000000,
		], true);
		$computed = $this->app()->repository('XF:TrendingContent')->createResult('hot', 7);
		$this->assertInstanceOf(TrendingResult::class, $computed);
		$this->actingAsGuestWhoCanView([$thread->node_id]);

		$this->assertContains($thread->thread_id, array_column($this->get()['results'], 'id'));
	}

	/**
	 * @param array<string, string> $input
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('invalidRequests')]
	public function test_a_value_the_forum_would_reject_is_a_400(array $input, string $parameter): void
	{
		$this->actingAsGuestWhoCanView([]);

		$reply = $this->request($input);

		$this->assertReplyIsError($reply, 400);
		$this->assertInstanceOf(Error::class, $reply);
		$error = $reply->getErrors()[0];
		$this->assertInstanceOf(ErrorMessage::class, $error);
		$this->assertSame('invalid_parameter', $error->getCode());
		$this->assertSame($parameter, $error->getParams()['parameter']);
	}

	/**
	 * @return array<string, array{array<string, string>, string}>
	 */
	public static function invalidRequests(): array
	{
		return [
			'unknown order' => [['order' => 'newest'], 'order'],
			'duration zero' => [['duration' => '0'], 'duration'],
			'duration too long' => [['duration' => '366'], 'duration'],
			'duration not a number' => [['duration' => 'week'], 'duration'],
			'unsupported content type' => [['content_type' => 'user'], 'content_type'],
			'negative container' => [
				['content_type' => 'thread', 'content_container_id' => '-1'], 'content_container_id',
			],
			'container without a type' => [['content_container_id' => '2'], 'content_type'],
			'limit zero' => [['limit' => '0'], 'limit'],
			'limit too large' => [['limit' => '201'], 'limit'],
		];
	}

	public function test_a_key_without_the_scope_is_refused(): void
	{
		$this->actingAsGuestWhoCanView([]);

		$this->assertReplyIsError($this->request([], ['thread:read', 'node:read']), 403);
		$this->assertReplyIsApiResult($this->request([]));
	}

	/**
	 * Visible threads in a forum of their own.
	 *
	 * @return list<Thread>
	 */
	private function threads(int $count): array
	{
		$node = $this->createNodeFixture('Trending ' . bin2hex(random_bytes(4)));

		$threads = [];
		for ($i = 1; $i <= $count; $i++)
		{
			$threads[] = $this->createThreadFixture($node, "Trending thread {$i} in {$node->node_id}");
		}

		return $threads;
	}

	/**
	 * @param list<Thread> $threads most trending first
	 * @param array<string, mixed> $values
	 */
	private function storeResult(array $threads, array $values): TrendingResult
	{
		$contentData = [];
		foreach ($threads AS $thread)
		{
			$contentData[] = [
				'content_type' => 'thread',
				'content_id' => $thread->thread_id,
				'content_date' => $thread->post_date,
				'content_container_id' => $thread->node_id,
				'raw_score' => 1.0,
				'score' => 50,
			];
		}

		$result = $this->createEntity('XF:TrendingResult', $values + [
			'order' => 'hot',
			'duration' => 7,
			'content_data' => $contentData,
		]);
		$this->assertInstanceOf(TrendingResult::class, $result);

		// the fixtures were saved as another visitor, whose permissions must not be reused
		$this->app()->em()->clearEntityCache();

		return $result;
	}

	/**
	 * @param list<int> $nodeIds
	 */
	private function actingAsGuestWhoCanView(array $nodeIds): User
	{
		$guest = $this->actingAsGuest(['general' => ['view' => true]]);
		foreach ($nodeIds AS $nodeId)
		{
			$this->setVisitorContentPermissions($guest, 'node', $nodeId, [
				'view' => true, 'viewOthers' => true, 'viewContent' => true,
			]);
		}

		return $guest;
	}

	/**
	 * @param array<string, string> $input
	 * @param list<string> $scopes
	 */
	private function request(array $input, array $scopes = [self::SCOPE]): AbstractReply
	{
		$this->actingAsApiKey([
			'is_super_user' => false,
			'allow_all_scopes' => false,
			'scopes' => array_fill_keys($scopes, true),
		]);

		return $this->dispatch('trending-content/', 'api', $input);
	}

	/**
	 * @param array<string, string> $input
	 *
	 * @return array<string, mixed>
	 */
	private function get(array $input = []): array
	{
		return $this->replyApiResult($this->request($input));
	}
}
