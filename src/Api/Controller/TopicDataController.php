<?php

namespace TryHackX\HomepageBlocks\Api\Controller;

use Flarum\Discussion\DiscussionRepository;
use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\HomepageBlocks\Api\TopicData;
use TryHackX\HomepageBlocks\Meta\MetaCorrections;
use TryHackX\HomepageBlocks\Meta\MetaIndexer;

class TopicDataController implements RequestHandlerInterface
{
    public function __construct(
        protected DiscussionRepository $discussions,
        protected MetaCorrections $corrections,
        protected MetaIndexer $indexer,
        protected TopicData $data
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $discussion = $this->discussions->findOrFail((int) $request->getAttribute('routeParameters')['id'], $actor);
        $actor->assertPermission($this->corrections->allows($actor, $discussion));

        $this->corrections->save($discussion, $actor, (array) (((array) $request->getParsedBody())['values'] ?? []));
        $this->indexer->indexDiscussion((int) $discussion->id);

        return new JsonResponse(['data' => $this->data->of($discussion)]);
    }
}
