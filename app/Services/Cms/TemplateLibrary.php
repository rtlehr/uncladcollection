<?php
namespace App\Services\Cms;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class TemplateLibrary
{
    public function metadata(object $row): array
    {
        $path = property_exists($row, 'library_thumbnail_path') ? $row->library_thumbnail_path : ($row->thumbnail_media_id ? DB::table('cms_media')->where('id',$row->thumbnail_media_id)->value('path') : null);
        $category = property_exists($row, 'library_category_name') ? $row->library_category_name : ($row->category_id ? DB::table('cms_template_categories')->where('id',$row->category_id)->value('name') : null);
        $url=$path ? Storage::disk('public')->url($path) : null;
        $base=rtrim(config('app.url'),'/');
        if ($url && $base && str_starts_with($url,$base.'/')) $url=substr($url,strlen($base));
        return ['category_id'=>$row->category_id, 'category'=>$category,
            'tags'=>json_decode($row->tags ?? '[]',true), 'thumbnail_media_id'=>$row->thumbnail_media_id,
            'thumbnail_url'=>$url,
            'created_at'=>$row->created_at,'updated_at'=>$row->updated_at];
    }
    public function rules(): array
    {
        return ['category_id'=>['sometimes','nullable','integer','exists:cms_template_categories,id'], 'tags'=>['sometimes','array','max:20'], 'tags.*'=>['required','string','max:40'], 'thumbnail_media_id'=>['sometimes','nullable','integer','exists:cms_media,id']];
    }
    public function encode(array $data): array
    {
        if (array_key_exists('tags',$data)) {
            $known=[];
            foreach (DB::table('cms_templates')->whereNotNull('tags')->orderBy('id')->pluck('tags') as $stored) {
                foreach (json_decode($stored,true) ?? [] as $tag) {
                    $known[mb_strtolower(trim($tag))] ??= trim($tag);
                }
            }
            $unique=[];
            foreach ($data['tags'] as $tag) {
                $tag=trim($tag);
                if ($tag==='') continue;
                $key=mb_strtolower($tag);
                $unique[$key] ??= $known[$key] ?? $tag;
            }
            $data['tags']=json_encode(array_values($unique),JSON_THROW_ON_ERROR);
        }
        return $data;
    }
    public function checkKey(string $key): void
    {
        if (preg_match('/^saved:([1-9][0-9]*)$/D',$key,$m) && DB::table('cms_templates')->where('id',$m[1])->exists()) return;
        foreach (['page'=>PageStarterTemplates::class,'footer'=>FooterStarterTemplates::class,'section'=>SectionStarterTemplates::class] as $type=>$service) {
            if (!str_starts_with($key,$type.':')) continue;
            foreach (app($service)->all() as $starter) if ($key===$type.':'.$starter['id']) return;
        }
        throw ValidationException::withMessages(['key'=>'Unknown template.']);
    }
}
