<?php

namespace App\Http\Controllers;

use App\Models\Like;
use App\Models\Comment;
use App\Services\InteractionEventPublisher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class InteractionController extends Controller
{
    public function __construct(
        private InteractionEventPublisher $publisher
    ) {}

    private function publishStats(string $event, int $poemId): void
    {
        $this->publisher->publish($event, [
            'poem_id' => $poemId,
            'like_count' => Like::where('poem_id', $poemId)->count(),
            'comment_count' => Comment::where('poem_id', $poemId)->count(),
        ]);
    }

    public function like(Request $request, int $poemId)
    {
        $userId = $request->attributes->get('auth_user_id');

        $like = Like::firstOrCreate([
            'poem_id' => $poemId,
            'user_id' => $userId,
        ]);

        if ($like->wasRecentlyCreated) {
            $this->publishStats('interaction.like.created', $poemId);
        }

        return response()->json([
            'message' => 'Like processed successfully.',
            'liked' => true,
            'like_count' => Like::where('poem_id', $poemId)->count(),
        ], $like->wasRecentlyCreated ? 201 : 200);
    }

    public function unlike(Request $request, int $poemId)
    {
        $userId = $request->attributes->get('auth_user_id');

        $deleted = Like::where('poem_id', $poemId)
            ->where('user_id', $userId)
            ->delete();

        if ($deleted > 0) {
            $this->publishStats('interaction.like.deleted', $poemId);
        }

        return response()->json([
            'message' => 'Unlike processed successfully.',
            'liked' => false,
            'like_count' => Like::where('poem_id', $poemId)->count(),
        ]);
    }

    public function stats(int $poemId)
    {
        return response()->json([
            'poem_id' => $poemId,
            'like_count' => Like::where('poem_id', $poemId)->count(),
            'comment_count' => Comment::where('poem_id', $poemId)->count(),
        ]);
    }

    public function comments(int $poemId)
    {
        $comments = Comment::where('poem_id', $poemId)
            ->latest()
            ->paginate(20);

        return response()->json([
            'poem_id' => $poemId,
            'data' => $comments,
        ]);
    }

    public function storeComment(Request $request, int $poemId)
    {
        $validator = Validator::make($request->all(), [
            'body' => ['required', 'string', 'max:5000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $comment = Comment::create([
            'poem_id' => $poemId,
            'user_id' => $request->attributes->get('auth_user_id'),
            'name' => $request->attributes->get('auth_user_name'),
            'body' => $validator->validated()['body'],
        ]);

        $this->publishStats('interaction.comment.created', $poemId);

        return response()->json([
            'message' => 'Comment created successfully.',
            'data' => $comment,
            'comment_count' => Comment::where('poem_id', $poemId)->count(),
        ], 201);
    }
}
