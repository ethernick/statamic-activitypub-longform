<?php

declare(strict_types=1);

namespace Ethernick\ActivityPubLongFormat\Http\Controllers;

use Ethernick\ActivityPubCore\Contracts\ActivityHandlerInterface;
use Ethernick\ActivityPubCore\Http\Controllers\BaseObjectController;
use Statamic\Facades\Entry;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ArticleController extends BaseObjectController implements ActivityHandlerInterface
{
    public static function getHandledActivityTypes(): array
    {
        return [
            'Create:Article',
            'Update:Article',
            'Delete:Article',
        ];
    }

    protected function getCollectionSlug(): ?string
    {
        return 'articles';
    }

    protected function returnIndexView(\Statamic\Contracts\Entries\Entry $actor): mixed
    {
        return null; // Articles are usually accessed via the outbox or profile
    }

    protected function returnShowView(\Statamic\Contracts\Entries\Entry $actor, \Statamic\Contracts\Entries\Entry $item): mixed
    {
        // For now return null or a specific view if needed
        return (new \Statamic\View\View)
            ->template('activitypub::article')
            ->layout('layout')
            ->with([
                'actor' => $actor,
                'article' => $item,
                'title' => $item->get('title') ?? 'Article'
            ]);
    }

    public function handleCreate(array $payload, mixed $localActor, mixed $externalActor): bool
    {
        Log::info("ArticleController: Handling Create Article");
        $object = $payload['object'] ?? null;
        if (!$object)
            return false;

        if ($externalActor && !$externalActor->id())
            $externalActor->save();

        // Stray Check
        $following = $localActor->get('following_actors', []) ?: [];
        $to = $object['to'] ?? [];
        $cc = $object['cc'] ?? [];
        if (!is_array($to))
            $to = [$to];
        if (!is_array($cc))
            $cc = [$cc];
        $addressed = array_merge($to, $cc);
        $myApId = $localActor->get('activitypub_id') ?: $localActor->absoluteUrl();
        $isMentioned = in_array($myApId, $addressed);

        // Replies
        $inReplyTo = $object['inReplyTo'] ?? null;
        $isReplyToKnown = false;
        if ($inReplyTo) {
            if (is_array($inReplyTo))
                $inReplyTo = $inReplyTo['id'] ?? $inReplyTo['url'] ?? $inReplyTo[0] ?? null;
            if (is_string($inReplyTo)) {
                $isReplyToKnown = Entry::query()->whereIn('collection', ['notes', 'articles'])->where('activitypub_id', $inReplyTo)->exists()
                    || Entry::find($inReplyTo);
            }
        }

        if (in_array($externalActor->id(), $following) || $isMentioned || $isReplyToKnown) {
            $this->createArticleEntry($object, $externalActor);
            return true;
        }

        return false;
    }

    public function handleUpdate(array $payload, mixed $localActor, mixed $externalActor): bool
    {
        Log::info("ArticleController: Handling Update Article");
        $object = $payload['object'] ?? null;
        if (!$object)
            return false;

        $id = $object['id'] ?? null;
        if (!$id)
            return false;

        $following = $localActor->get('following_actors', []) ?: [];
        $followedBy = $localActor->get('followed_by_actors', []) ?: [];
        $isConnected = in_array($externalActor->id(), $following) || in_array($externalActor->id(), $followedBy);

        $existing = Entry::query()->where('collection', 'articles')->where('activitypub_id', $id)->first();

        if ($isConnected || $existing) {
            if ($existing) {
                if (isset($object['content'])) {
                    $existing->set('content', $object['content']);
                }
                if (isset($object['name'])) {
                    $existing->set('title', $object['name']);
                }
                if (isset($object['summary'])) {
                    $existing->set('summary', $object['summary']);
                }

                $existing->save();
            } else {
                // If it doesn't exist but we are connected, maybe we should create it?
                // For now, mirroring QuestionController logic which only updates if existing in this block if already created, 
                // but actually QuestionController logic for update says: if isConnected OR existing.
                // If isConnected is true but !existing, we might want to create it?
                // QuestionController doesn't create in handleUpdate.
                // But wait, the Update activity might update an object we missed?
                // Usually Update is for existing objects.
            }
            return true;
        }
        return false;
    }

    public function handleDelete(array $payload, mixed $localActor, mixed $externalActor): bool
    {
        $object = $payload['object'] ?? null;
        $objectId = is_string($object) ? $object : ($object['id'] ?? null);
        if (!$objectId)
            return false;

        $existing = Entry::query()->where('collection', 'articles')->where('activitypub_id', $objectId)->first();
        if ($existing) {
            $existingActor = $existing->get('actor');
            if (is_array($existingActor))
                $existingActor = $existingActor[0] ?? null;

            if ($existingActor === $externalActor->id()) {
                $existing->delete();
                return true;
            }
        }
        return false;
    }

    protected function createArticleEntry($object, $authorActor)
    {
        $id = $object['id'] ?? null;
        if ($id) {
            $existing = Entry::query()->where('collection', 'articles')->where('activitypub_id', $id)->first();
            if ($existing)
                return $existing;
        }

        $uuid = (string) Str::uuid();
        $content = $object['content'] ?? '';
        $name = $object['name'] ?? '';
        $dateStr = $object['published'] ?? $object['updated'] ?? null;
        $date = $dateStr ? \Illuminate\Support\Carbon::parse($dateStr) : now();
        $published = $date->toIso8601String();

        $summary = $object['summary'] ?? null;
        $sensitive = $object['sensitive'] ?? false;

        // Use name as title if available, otherwise strip tags from content or use summary or fallback
        $title = $name;
        if (empty($title)) {
            $title = $summary ?: Str::limit(strip_tags($content), 50);
        }

        $article = Entry::make()
            ->collection('articles')
            ->id($uuid)
            ->slug($uuid)
            ->date($date)
            ->data([
                'title' => $title,
                'content' => $content,
                'actor' => $authorActor->id(),
                'date' => $published,
                'activitypub_id' => $id,
                'activitypub_json' => json_encode($object),
                'is_internal' => false,
                'sensitive' => $sensitive,
                'summary' => $summary,
            ]);

        // Mentions
        $mentioned = [];
        if (isset($object['tag']) && is_array($object['tag'])) {
            foreach ($object['tag'] as $tag) {
                if (($tag['type'] ?? '') === 'Mention' && isset($tag['href'])) {
                    $mentioned[] = $tag['href'];
                }
            }
        }
        if (!empty($mentioned)) {
            $article->set('mentioned_urls', array_values(array_unique($mentioned)));
        }

        $article->save();
        return $article;
    }
}
