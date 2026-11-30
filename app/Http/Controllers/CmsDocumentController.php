<?php
namespace App\Http\Controllers;
use App\Models\CmsDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
class CmsDocumentController extends Controller {
    private function permitted(Request $request, CmsDocument $document): bool {
        return $document->enabled && ($document->access==='public' || ($request->user() && $request->user()->hasVerifiedEmail()));
    }
    public function metadata(Request $request) {
        $ids=$request->validate(['ids'=>'required|array|list|max:30','ids.*'=>'required|uuid'])['ids'];
        return response()->json(CmsDocument::whereIn('public_id',$ids)->where('enabled',true)->get()->filter(fn($d)=>$this->permitted($request,$d))->map(fn($d)=>$d->metadata())->values())->header('Cache-Control','private, no-store');
    }
    public function download(Request $request, string $id) {
        $document=CmsDocument::where('public_id',$id)->firstOrFail();
        abort_unless($this->permitted($request,$document),404);
        $disk=Storage::disk('cms-documents');
        abort_unless($disk->exists($document->path),404);
        $response=$disk->download($document->path,$document->filename,['Content-Type'=>'application/octet-stream','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
        $document->increment('download_count');
        return $response;
    }
}
