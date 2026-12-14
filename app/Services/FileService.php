<?php
namespace App\Services;
use App\Models\{Clinic,Document,Pet,Visit,Admission,LabExam};
use App\Support\ClinicContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\ValidationException;

class FileService
{
    public function store(UploadedFile $file,array $data,int $userId): Document
    {
        $mimes=['application/pdf'=>'pdf','image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
        if(!isset($mimes[$file->getMimeType()]) || $file->getSize()>10*1024*1024) $this->fail('Solo se permiten PDF o imágenes de hasta 10 MB.');
        return DB::transaction(function()use($file,$data,$userId,$mimes){
            $clinic=Clinic::whereKey(app(ClinicContext::class)->id())->lockForUpdate()->firstOrFail();
            Pet::findOrFail($data['pet_id']);
            foreach(['visit_id'=>Visit::class,'admission_id'=>Admission::class,'exam_id'=>LabExam::class] as $key=>$model) {
                if(!empty($data[$key])) $model::where('pet_id',$data['pet_id'])->findOrFail($data[$key]);
            }
            if(Document::sum('bytes')+$file->getSize()>$clinic->plan->storage_mb*1024*1024) $this->fail('Se alcanzó el almacenamiento del plan.');
            $path=$file->storeAs('clinics/'.$clinic->id.'/documents',\Illuminate\Support\Str::uuid().'.'.$mimes[$file->getMimeType()],'local');
            try {
                $version=1;
                if(!empty($data['exam_id'])) $version=1+(int)Document::where('exam_id',$data['exam_id'])->max('version');
                $doc=Document::create($data+['path'=>$path,'mime'=>$file->getMimeType(),'bytes'=>$file->getSize(),'user_id'=>$userId,'version'=>$version]);
                Audit::record('document.uploaded','documents',$doc->id); return $doc;
            } catch(\Throwable $e) { Storage::disk('local')->delete($path); throw $e; }
        });
    }
    private function fail(string $message): never { throw ValidationException::withMessages(['file'=>$message]); }
}
