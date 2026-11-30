<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\CmsDocument;
use App\Services\AdminActivityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
class CmsDocumentController extends Controller {
    public function index(Request $request) {
        $search=$request->validate(['search'=>'nullable|string|max:200'])['search']??'';
        $documents=CmsDocument::query()->when($search,fn($q)=>$q->where(fn($q)=>$q->where('title','like','%'.$search.'%')->orWhere('category','like','%'.$search.'%')))->orderBy('title')->paginate(25)->withQueryString();
        return Inertia::render('Admin/Documents/Index',['documents'=>$documents,'search'=>$search]);
    }
    public function catalog(Request $request) {
        $search=$request->validate(['search'=>'nullable|string|max:200','ids'=>'nullable|array|list|max:30','ids.*'=>'uuid']);
        $q=CmsDocument::query();
        if (!empty($search['ids'])) $q->whereIn('public_id',$search['ids']);
        elseif (!empty($search['search'])) $q->where(fn($q)=>$q->where('title','like','%'.$search['search'].'%')->orWhere('category','like','%'.$search['search'].'%'));
        return response()->json($q->orderBy('title')->limit(100)->get()->map(fn($d)=>$d->metadata()))->header('Cache-Control','private, no-store');
    }
    public function store(Request $request) { return $this->save($request,null); }
    public function update(Request $request, CmsDocument $document) { return $this->save($request,$document); }
    private function save(Request $request, ?CmsDocument $document) {
        $data=$request->validate(['title'=>'required|string|max:200','description'=>'nullable|string|max:2000','category'=>'nullable|string|max:100','thumbnail_url'=>['nullable','string','max:2048','regex:~\A(?:https://[^\s\\\\]+|/(?!/)[^\s\\\\]*)\z~i'],'access'=>'required|in:public,verified','enabled'=>'required|boolean','file'=>[$document?'nullable':'required','file','max:10240','extensions:pdf,docx,xlsx,txt']]);
        $file=$request->file('file'); unset($data['file']); $disk=Storage::disk('cms-documents'); $newPath=null; $oldPath=null;
        if ($file) {
            $extension=strtolower($file->getClientOriginalExtension());
            $request->validate(['file'=>'mimes:'.$extension]);
            if (in_array($extension,['docx','xlsx'],true)) {
                if (!class_exists(\ZipArchive::class)) throw ValidationException::withMessages(['file'=>'Office uploads require the PHP ZIP extension.']);
                $zip=new \ZipArchive();
                if ($zip->open($file->getRealPath(),\ZipArchive::CHECKCONS)!==true) throw ValidationException::withMessages(['file'=>'Invalid Office document.']);
                try {
                    $entry=$extension==='docx'?'word/document.xml':'xl/workbook.xml';
                    if ($zip->locateName($entry)===false || $zip->locateName('[Content_Types].xml')===false) throw ValidationException::withMessages(['file'=>'Invalid Office document.']);
                    for ($i=0;$i<$zip->numFiles;$i++) if (str_contains(strtolower($zip->getNameIndex($i)),'vbaproject')) throw ValidationException::withMessages(['file'=>'Macro-enabled documents are not allowed.']);
                } finally { $zip->close(); }
            }
            $base=Str::limit(Str::slug(pathinfo($file->getClientOriginalName(),PATHINFO_FILENAME)),180,'')?:'document';
            $newPath=$disk->putFileAs('files',$file,Str::uuid().'.'.$extension);
            if (!$newPath) throw ValidationException::withMessages(['file'=>'Unable to save document.']);
            $data+=['path'=>$newPath,'filename'=>$base.'.'.$extension,'extension'=>$extension,'size'=>$file->getSize()];
        }
        try {
            DB::transaction(function() use ($document,$data,$newPath,&$oldPath) {
                if ($document) {
                    $document=CmsDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
                    if ($newPath) $oldPath=$document->path;
                    $document->update($data);
                } else { $document=CmsDocument::create($data+['public_id'=>(string)Str::uuid()]); }
                app(AdminActivityService::class)->log($oldPath?'cms_document_replaced':'cms_document_saved',$document);
            });
        } catch (\Throwable $e) { if ($newPath) $disk->delete($newPath); throw $e; }
        if ($oldPath) { try { $disk->delete($oldPath); } catch (\Throwable $e) { report($e); } }
        return back()->with('success','Document saved.');
    }
}
