<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SystemCustomization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\EmailTemplateContent;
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
                $templates[$kind]=$custom->scope('email_template_versions',$id)->where('template_key',$kind)->orderByDesc('version')->get(['id','version','status','subject_template','body_template'])->map(function($row) use($kind) {
                    try { $data=EmailTemplateContent::read($kind,$row->subject_template,$row->body_template); } catch (\Throwable) { $data=null; }
                    if ($data) { $row->body_template=$data['body']; $row->design=$data; }
                    return $row;
                });
            }
            $scopes[$key]=['edition_id'=>$id,'colors'=>array_replace(SystemCustomization::COLORS,array_intersect_key((array)$custom->branding($id),SystemCustomization::COLORS)),
                'branding'=>$branding->map(fn($r)=>['version'=>$r->version,'status'=>$r->status,'colors'=>array_intersect_key((array)$r,SystemCustomization::COLORS)]),'templates'=>$templates];
        }
        return Inertia::render('admin/system-customization',['scopes'=>$scopes,'defaults'=>SystemCustomization::COLORS,'subjects'=>SystemCustomization::TEMPLATES,'senderDefault'=>config('mail.from.name'),'variables'=>array_map(fn($kind)=>EmailTemplateContent::variables($kind),array_combine(array_keys(SystemCustomization::TEMPLATES),array_keys(SystemCustomization::TEMPLATES)))]);
    }

    public function publish(Request $request, SystemCustomization $custom)
    {
        $v=$request->validate(['kind'=>'required|in:branding,committee_invitation,registration_approved,certificate_issued','scope'=>'required|in:global,edition',
            'edition_id'=>'nullable|integer','base_version'=>'required|integer|min:0',
            'colors'=>'required_if:kind,branding|array','subject'=>'required_unless:kind,branding|nullable|string|max:150','body'=>'nullable|string|max:80000','sender'=>'nullable|string|max:150','email_color'=>'nullable|string|max:7','email_header'=>'nullable|string|max:150','email_footer'=>'nullable|string|max:150']);
        $branding=$v['kind']==='branding';
        if ($branding) $data=array_intersect_key(SystemCustomization::palette($v['colors']),SystemCustomization::COLORS);
        else {
            try {
                if (isset($v['sender'])) {
                    $body=EmailTemplateContent::encode($v['kind'],$v['subject'],$v['body']??'',$v['sender'],$v['email_color']??'#032902',$v['email_header']??'',$v['email_footer']??'');
                } else {
                    $body=$v['body']??'';
                    if (str_starts_with($body,EmailTemplateContent::PREFIX) || !SystemCustomization::validMail($v['subject'],$body)) throw new \InvalidArgumentException('Use a valid subject and message.');
                }
            } catch (\Throwable) { throw ValidationException::withMessages(['body'=>'Check the subject, sender, color contrast, supported variables and message formatting.']); }
            $data=['subject_template'=>trim($v['subject']),'body_template'=>trim($body),'template_key'=>$v['kind']];
        }
        DB::transaction(function() use($request,$custom,$v,$branding,$data){
            $admin=DB::table('users')->where('id',$request->user()->id)->where('account_type','super_admin')->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();
            abort_unless($admin,403);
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
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'actor_type'=>'personnel','actor_user_id'=>$admin->id,'actor_role'=>'super_admin','module'=>'configuration','action'=>$branding?'branding.published':'email_template.published','subject_type'=>$branding?'branding_version':'email_template_version','subject_id'=>(string)$id,'result'=>'success','reason'=>null,'metadata'=>json_encode(['edition_id'=>$edition,'kind'=>$v['kind'],'version'=>$latest+1],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
        });
        // Refresh the document so root semantic CSS changes immediately, not only on the next login.
        return $request->header('X-Inertia') ? Inertia::location('/admin/system-customization') : redirect('/admin/system-customization',303);
    }
}
