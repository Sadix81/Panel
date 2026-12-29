<?php

namespace Modules\Blog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class BlogPost extends Model
{
    protected $fillable = ['title', 'image', 'body', 'body_html', 'published', 'topic'];

    protected $casts = ['published' => 'boolean'];

    public function scopePublished($query)
    {
        return $query->where('published', true)->latest('created_at')->latest('id');
    }

    public function summary(): array
    {
        return ['id' => $this->id, 'title' => $this->title, 'image' => asset($this->image),
            'topic' => $this->topic, 'views' => (int) $this->views,
            'excerpt' => mb_substr(Str::squish($this->body), 0, 75),
            'published_time' => $this->created_at->timestamp, 'modified_time' => $this->updated_at->timestamp];
    }
}
