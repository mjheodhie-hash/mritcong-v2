<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SystemCustomization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class SystemCustomizationController extends Controller
{
    public function index(SystemCustomization $custom)
    {
        $edition=$custom->currentEdition();
        $scopes=[];
        foreach (array_filter(['global'=>null,'edition'=>$edition],fn($id,$key)=>$key==='global'||$id!==null,ARRAY_FILTER_USE_BOTH) as $key=>$id) {
            $branding=$custom->scope('branding_versions',$id)->orderByDesc('version')->get();
            $templates=[];
            foreach(SystemCustomization::TEMPLATES as $kind=>$subject) {
                $templates[$kind]=$custom->scope('email_template_versions',$id)->where('template_key',$kind)->orderByDesc('version')->get(['id','version','status','subject_template','body_template']);
            }
            $scopes[$key]=['edition_id'=>$id,'colors'=>array_replace(SystemCustomization::COLORS,array_intersect_key((array)$custom->branding($id),SystemCustomization::COLORS)),
                'branding'=>$branding->map(fn($r)=>['version'=>$r->version,'status'=>$r->status,'colors'=>array_intersect_key((array)$r,SystemCustomization::COLORS)]),'templates'=>$templates];
        }
        return Inertia::render('admin/system-customization',['scopes'=>$scopes,'defaults'=>SystemCustomization::COLORS,'subjects'=>SystemCustomization::TEMPLATES]);
    }

    public function publish(Request $request, SystemCustomization $custom)
    {
        $v=$request->validate(['kind'=>'required|in:branding,registration_approved,certificate_issued','scope'=>'required|in:global,edition',
            'edition_id'=>'nullable|integer','base_version'=>'required|integer|min:0','password'=>'required|string|max:128','confirmed'=>'accepted','reason'=>'required|string|max:1000',
            'colors'=>'required_if:kind,branding|array','subject'=>'required_unless:kind,branding|nullable|string|max:150','body'=>'required_unless:kind,branding|nullable|string|max:5000']);
        $branding=$v['kind']==='branding';
        if ($branding) $data=array_intersect_key(SystemCustomization::palette($v['colors']),SystemCustomization::COLORS);
        else {
            if (!SystemCustomization::validMail($v['subject'],$v['body'])) throw ValidationException::withMessages(['subject'=>'Use plain text and a single-line subject.']);
            $data=['subject_template'=>trim($v['subject']),'body_template'=>trim($v['body']),'template_key'=>$v['kind']];
        }
        DB::transaction(function() use($request,$custom,$v,$branding,$data){
            $admin=DB::table('users')->where('id',$request->user()->id)->where('account_type','super_admin')->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();
            abort_unless($admin,403);
            if(!Hash::check($v['password'],$admin->password)) throw ValidationException::withMessages(['password'=>'Incorrect password.']);
            $edition=null;
            if($v['scope']==='edition') {
                $current=DB::table('congress_editions')->where('is_current',true)->where('status','published')->lockForUpdate()->first();
                if(!$current || (int)$current->id!==(int)($v['edition_id']??0)) throw ValidationException::withMessages(['scope'=>'Current edition changed. Reload before publishing.']);
                $edition=(int)$current->id;
            } elseif (!empty($v['edition_id'])) throw ValidationException::withMessages(['scope'=>'Global configuration cannot target an edition.']);
            $table=$branding?'branding_versions':'email_template_versions';
            $scope=$custom->scope($table,$edition);
            if(!$branding)$scope->where('template_key',$v['kind']);
            $latest=(int)(clone $scope)->max('version');
            if($latest!==(int)$v['base_version']) throw ValidationException::withMessages(['base_version'=>'Configuration changed. Reload before publishing.']);
            $now=now();
            (clone $scope)->where('status','published')->update(['status'=>'retired','retired_at'=>$now,'updated_at'=>$now]);
            $id=DB::table($table)->insertGetId($data+['congress_edition_id'=>$edition,'version'=>$latest+1,'status'=>'published','created_by'=>$admin->id,'published_by'=>$admin->id,'published_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'actor_type'=>'personnel','actor_user_id'=>$admin->id,'actor_role'=>'super_admin','module'=>'configuration','action'=>$branding?'branding.published':'email_template.published','subject_type'=>$branding?'branding_version':'email_template_version','subject_id'=>(string)$id,'result'=>'success','reason'=>$v['reason'],'metadata'=>json_encode(['edition_id'=>$edition,'kind'=>$v['kind'],'version'=>$latest+1],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
        });
        // Refresh the document so root semantic CSS changes immediately, not only on the next login.
        return $request->header('X-Inertia') ? Inertia::location('/admin/system-customization') : redirect('/admin/system-customization',303);
    }
}
