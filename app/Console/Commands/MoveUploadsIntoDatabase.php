<?php

namespace App\Console\Commands;

use App\Models\Comment;
use App\Models\Media;
use App\Models\Message;
use App\Models\Post;
use App\Models\Story;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Moves uploads that still sit on the public disk into the media table, and
 * rewrites the rows that point at them. Safe to run more than once: files
 * already in the database are skipped.
 */
class MoveUploadsIntoDatabase extends Command
{
    protected $signature = 'media:import {--prune : delete the files from disk after a successful import}';

    protected $description = 'Import uploads from storage/app/public into the database';

    public function handle(): int
    {
        $columns = [
            [Post::class, 'image'],
            [Story::class, 'image'],
            [User::class, 'avatar'],
            [Message::class, 'image'],
            [Message::class, 'audio'],
            [Comment::class, 'audio'],
        ];

        $moved = 0;

        foreach ($columns as [$model, $column]) {
            $model::query()->whereNotNull($column)->where($column, 'not like', 'media:%')
                ->chunkById(200, function ($rows) use ($model, $column, &$moved) {
                    foreach ($rows as $row) {
                        $path = (string) $row->{$column};

                        if (! Storage::disk('public')->exists($path)) {
                            continue;
                        }

                        $bytes = Storage::disk('public')->get($path);
                        $mime = Storage::disk('public')->mimeType($path) ?: 'application/octet-stream';

                        $media = Media::create([
                            'folder' => dirname($path) === '.' ? '' : dirname($path),
                            'mime' => $mime,
                            'byte_size' => strlen($bytes),
                            'data' => $bytes,
                        ]);

                        $row->forceFill([$column => 'media:'.$media->id])->save();
                        $moved++;

                        if ($this->option('prune')) {
                            Storage::disk('public')->delete($path);
                        }
                    }
                });
        }

        $this->info("Imported {$moved} file(s) into the database.");

        return self::SUCCESS;
    }
}
