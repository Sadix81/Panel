<?php

namespace Modules\Blog\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Modules\Blog\Models\BlogPost;

class LocalFashionBlogSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $posts = json_decode(file_get_contents(__DIR__.'/articles.json'), true, flags: JSON_THROW_ON_ERROR);
        File::ensureDirectoryExists(public_path('images/blog'));
        foreach ($posts as $post) {
            $image = 'images/blog/sample-'.$post['cover'].'.jpg';
            if (! File::exists(public_path($image))) {
                File::copy(public_path('images/demo/fashion/'.$post['cover'].'.jpg'), public_path($image));
            }
            BlogPost::firstOrCreate(['title' => $post['title']], [
                'image' => $image, 'published' => true, 'body' => $post['body'], 'topic' => $post['topic'],
            ]);
        }
    }
}
