<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Models\ProductComment;
use App\Domain\Community\Models\ProductCommentUpvote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Threaded product discussion comments on /products/{slug}:
 * post root comments, post nested replies, upvote/un-upvote, and delete.
 */
class ProductCommentController extends Controller
{
    public function store(Request $request, string $slug): RedirectResponse
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('status', ProductStatus::Published->value)
            ->firstOrFail();

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:3000'],
            'parent_id' => ['nullable', 'integer'],
        ]);

        $parentId = null;
        if (! empty($validated['parent_id'])) {
            $parent = ProductComment::query()
                ->where('id', (int) $validated['parent_id'])
                ->where('product_id', $product->id)
                ->whereNull('hidden_at')
                ->first();

            if ($parent === null) {
                return back()->withErrors(['parent_id' => 'Parent comment not found for this product.']);
            }
            $parentId = $parent->id;
        }

        ProductComment::create([
            'product_id' => $product->id,
            'user_id' => $request->user()->id,
            'parent_id' => $parentId,
            'body' => trim($validated['body']),
            'upvotes_count' => 0,
        ]);

        return back()->with('toast', [
            'id' => uniqid('t', true),
            'message' => 'Comment posted.',
            'variant' => 'success',
        ]);
    }

    public function toggleUpvote(Request $request, ProductComment $comment): JsonResponse
    {
        abort_if($comment->hidden_at !== null, 404);

        $result = DB::transaction(function () use ($request, $comment) {
            $locked = ProductComment::query()->whereKey($comment->id)->lockForUpdate()->firstOrFail();
            $existing = ProductCommentUpvote::query()
                ->where('comment_id', $locked->id)
                ->where('user_id', $request->user()->id)
                ->first();

            if ($existing) {
                $existing->delete();
                if ($locked->upvotes_count > 0) {
                    $locked->decrement('upvotes_count');
                }
                $locked->refresh();

                return ['upvoted' => false, 'upvotes_count' => (int) $locked->upvotes_count];
            }

            ProductCommentUpvote::create([
                'comment_id' => $locked->id,
                'user_id' => $request->user()->id,
            ]);
            $locked->increment('upvotes_count');
            $locked->refresh();

            return ['upvoted' => true, 'upvotes_count' => (int) $locked->upvotes_count];
        });

        return response()->json($result);
    }

    public function destroy(Request $request, ProductComment $comment): RedirectResponse
    {
        $user = $request->user();
        $isMod = $user->hasAnyRole(['moderator', 'admin', 'super_admin']);
        abort_unless($isMod || $comment->user_id === $user->id, 403);

        $comment->delete();

        return back()->with('toast', [
            'id' => uniqid('t', true),
            'message' => 'Comment deleted.',
            'variant' => 'success',
        ]);
    }
}
