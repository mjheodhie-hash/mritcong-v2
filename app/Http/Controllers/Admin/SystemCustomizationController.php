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
    public function index(SystemCustomization $custom, ?int $edition=null)
    {
        $target=$edition;
        if($target!==null) abort_unless(DB::table('congress_editions')->where('id',$target)->whereIn('status',['draft','published'])->exists(),404);
        $edition=$target??$custom->currentEdition();
        $scopes=[];
        $homepage=app(\App\Http\Controllers\PublicHomeController::class);
        foreach (array_filter(['global'=>null,'edition'=>$edition],fn($id,$key)=>$key==='global'||$id!==null,ARRAY_FILTER_USE_BOTH) as $key=>$id) {
            $branding=$custom->scope('branding_versions',$id)->orderByDesc('version')->get(['version','status',...array_keys(SystemCustomization::COLORS)]);
            $effective=$custom->branding($id);
            $templates=[];
            foreach(SystemCustomization::TEMPLATES as $kind=>$subject) {
                $templates[$kind]=$custom->scope('email_template_versions',$id)->where('template_key',$kind)->orderByDesc('version')->get(['id','version','status','subject_template','body_template'])->map(function($row) use($kind) {
                    try { $data=EmailTemplateContent::read($kind,$row->subject_template,$row->body_template); } catch (\Throwable) { $data=null; }
                    if ($data) { $row->body_template=$data['body']; $data['logo_url']=isset($data['logo'])?EmailTemplateContent::logoUrl((int)$row->id,$data['logo']):null; unset($data['logo']); $row->design=$data; }
                    return $row;
                });
            }
            $previewEdition=$id===null?null:DB::table('congress_editions')->where('id',$id)->first();
            $scopes[$key]=['edition_id'=>$id,'homepage'=>$homepage->pageData($previewEdition??$homepage->publicEdition()),'preview_values'=>$previewEdition?SystemCustomization::mailValues($previewEdition,'Sample Attendee'):[],'colors'=>array_replace(SystemCustomization::COLORS,array_intersect_key((array)$effective,SystemCustomization::COLORS)),
                'branding'=>$branding->map(fn($r)=>['version'=>$r->version,'status'=>$r->status,'colors'=>array_intersect_key((array)$r,SystemCustomization::COLORS)]),'templates'=>$templates,
                'media'=>['logo_url'=>SystemCustomization::mediaUrl($effective,'logo'),'banner_url'=>SystemCustomization::mediaUrl($effective,'banner'),'organizers'=>SystemCustomization::organizers($effective),'organizer_contact'=>SystemCustomization::organizerContact($effective)]];
        }
        return Inertia::render('admin/system-customization',['configurationEditionId'=>$target,'scopes'=>$scopes,'defaults'=>SystemCustomization::COLORS,'subjects'=>SystemCustomization::TEMPLATES,'senderDefault'=>config('mail.from.name'),'variables'=>array_map(fn($kind)=>EmailTemplateContent::variables($kind),array_combine(array_keys(SystemCustomization::TEMPLATES),array_keys(SystemCustomization::TEMPLATES)))]);
    }

    // Published email branding is intentionally public; never return any template text or recipient data.
    public function logo(int $version, string $digest)
    {
        $row=DB::table('email_template_versions')->where('id',$version)->whereIn('status',['published','retired'])->first();
        abort_unless($row,404);
        try {
            $data=EmailTemplateContent::read($row->template_key,$row->subject_template,$row->body_template);
            $bytes=isset($data['logo'])?EmailTemplateContent::logoBytes($data['logo']):null;
        } catch (\Throwable) { abort(404); }
        abort_unless($bytes!==null && hash_equals(hash('sha256',$bytes),$digest),404);
        return response($bytes,200,['Content-Type'=>'image/png','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'no-store']);
    }

    public function brandImage(int $version, string $kind, string $digest)
    {
        $row=DB::table('branding_versions')->where('id',$version)->whereIn('status',['published','retired'])->first();
        abort_unless($row,404);
        $bytes=SystemCustomization::mediaBytes($row,$kind);
        abort_unless($bytes!==null && hash_equals(hash('sha256',$bytes),$digest),404);
        return response($bytes,200,['Content-Type'=>$kind==='logo'?'image/png':'image/jpeg','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'public, max-age=86400']);
    }

    public function currentBrandImage(string $kind, SystemCustomization $custom)
    {
        $url=SystemCustomization::mediaUrl($custom->branding($custom->currentEdition()),'logo');
        return redirect($url ?? ($kind==='icon'?'/brand/mritc-icon.png':'/brand/mritc-logo.webp'))->header('Cache-Control','no-store');
    }

    public function publish(Request $request, SystemCustomization $custom, ?int $edition=null)
    {
        $v=$request->validate(['kind'=>['required',\Illuminate\Validation\Rule::in(['branding',...array_keys(SystemCustomization::TEMPLATES)])],'scope'=>'required|in:global,edition',
            'edition_id'=>'nullable|integer','base_version'=>'required|integer|min:0','shared_design'=>'sometimes|boolean','template_versions'=>'required_if:shared_design,1|array','template_versions.*'=>'integer|min:0',
            'colors'=>'required_if:kind,branding|array','subject'=>'required_unless:kind,branding|nullable|string|max:150','body'=>'nullable|string|max:80000','sender'=>'nullable|string|max:150','email_color'=>'nullable|string|max:7','email_header'=>'nullable|string|max:150','email_footer'=>'nullable|string|max:150','email_logo'=>'nullable|file|max:512','remove_logo'=>'sometimes|boolean',
            'system_logo'=>'nullable|file|max:512','remove_system_logo'=>'sometimes|boolean',
            'system_banner'=>'nullable|file|max:2048','remove_system_banner'=>'sometimes|boolean',
            'update_organizers'=>'sometimes|boolean','organizers'=>'nullable|array|max:12','organizers.*'=>'required|string|max:150','organizer_contact'=>'nullable|array:organization,person,phone,email,website','organizer_contact.organization'=>'required_with:organizer_contact|string|max:150','organizer_contact.person'=>'required_with:organizer_contact|string|max:150','organizer_contact.phone'=>['required_with:organizer_contact','string','max:40','regex:/^[+0-9(). -]{7,40}$/D'],'organizer_contact.email'=>'required_with:organizer_contact|email:rfc|max:254','organizer_contact.website'=>['required_with:organizer_contact','url:https','max:500']]);
        $target=$edition;
        if($target!==null && ($v['scope']!=='edition'||(int)($v['edition_id']??0)!==$target)) throw ValidationException::withMessages(['scope'=>'Select this congress edition.']);
        $branding=$v['kind']==='branding';
        $shared=!empty($v['shared_design']);
        if($shared&&($branding||!isset($v['sender'])))throw ValidationException::withMessages(['shared_design'=>'Choose a valid email design.']);
        $systemMedia=[];
        foreach (['logo','banner'] as $kind) {
            $field='system_'.$kind; $removeField='remove_system_'.$kind;
            if ($request->hasFile($field) || !empty($v[$removeField])) {
                if (!$branding || ($request->hasFile($field) && !empty($v[$removeField]))) throw ValidationException::withMessages([$field=>'Choose either upload or remove in Appearance.']);
                if (!empty($v[$removeField])) { $systemMedia[$kind]=null; continue; }
                try {
                    $bytes=file_get_contents($request->file($field)->getRealPath());
                    $systemMedia[$kind]=$kind==='logo'?EmailTemplateContent::normalizeLogo($bytes):SystemCustomization::normalizeBanner($bytes);
                } catch (\Throwable) { throw ValidationException::withMessages([$field=>$kind==='logo'?'Use a JPEG, PNG, GIF, BMP, WebP or AVIF up to 512 × 512 pixels and 512 KB (optimized PNG up to 96 KB).':'Use a JPEG, PNG, GIF, BMP, WebP or AVIF, 320–1600 pixels wide, 100–900 pixels high, up to 2 MB (optimized JPEG up to 300 KB).']); }
            }
        }
        if ($branding && (array_key_exists('organizers',$v) || !empty($v['update_organizers']))) {
            $names=array_values(array_map('trim',$v['organizers']??[]));
            foreach($names as $name) if ($name==='' || preg_match('/[\x00-\x1f\x7f]/u',$name)) throw ValidationException::withMessages(['organizers'=>'Enter one organization name per line.']);
            if(count(array_unique(array_map('mb_strtolower',$names)))!==count($names)) throw ValidationException::withMessages(['organizers'=>'Do not repeat organization names.']);
            $systemMedia['organizers']=$names;
        }
        if ($branding && isset($v['organizer_contact'])) { $systemMedia['organizer_contact']=array_map('trim',$v['organizer_contact']); }
        $logo=null; $remove=(bool)($v['remove_logo']??false);
        if ($request->hasFile('email_logo')) {
            if ($branding || $remove || !isset($v['sender'])) throw ValidationException::withMessages(['email_logo'=>'Select either upload or remove on an email template.']);
            try { $logo=EmailTemplateContent::normalizeLogo(file_get_contents($request->file('email_logo')->getRealPath())); }
            catch (\Throwable) { throw ValidationException::withMessages(['email_logo'=>'Upload a JPEG, PNG, GIF, BMP, WebP or AVIF up to 512 by 512 pixels and 512 KB, with an optimized PNG size up to 96 KB.']); }
        }
        if ($remove && ($branding || !isset($v['sender']))) throw ValidationException::withMessages(['email_logo'=>'Remove a logo from an email template only.']);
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
        DB::transaction(function() use($request,$custom,$v,$branding,$data,$logo,$remove,$systemMedia,$target,$shared){
            $admin=DB::table('users')->where('id',$request->user()->id)->where('account_type','super_admin')->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();
            abort_unless($admin,403);
            $edition=null;
            if($v['scope']==='edition') {
                $current=$target!==null ? DB::table('congress_editions')->where('id',$target)->whereIn('status',['draft','published'])->lockForUpdate()->first() : DB::table('congress_editions')->where('is_current',true)->where('status','published')->lockForUpdate()->first();
                if(!$current || (int)$current->id!==(int)($v['edition_id']??0)) throw ValidationException::withMessages(['scope'=>'Current edition changed. Reload before publishing.']);
                $edition=(int)$current->id;
            } elseif (!empty($v['edition_id'])) throw ValidationException::withMessages(['scope'=>'Global configuration cannot target an edition.']);
            $table=$branding?'branding_versions':'email_template_versions';
            $scope=$custom->scope($table,$edition);
            if(!$branding)$scope->where('template_key',$v['kind']);
            $latest=(int)(clone $scope)->max('version');
            if($latest!==(int)$v['base_version']) throw ValidationException::withMessages(['base_version'=>'Configuration changed. Reload before publishing.']);
            // Apply one common design to every email kind in the selected scope, without changing message text.
            if($shared){
                $versions=$v['template_versions']??[];
                if(array_diff(array_keys(SystemCustomization::TEMPLATES),array_keys($versions))||array_diff(array_keys($versions),array_keys(SystemCustomization::TEMPLATES)))throw ValidationException::withMessages(['template_versions'=>'Reload the email design before publishing.']);
                $reference=(clone $scope)->where('status','published')->first()??($edition!==null?$custom->scope($table,null)->where('template_key',$v['kind'])->where('status','published')->first():null);
                try{
                    $referenceDesign=$reference?EmailTemplateContent::read($v['kind'],$reference->subject_template,$reference->body_template):null;
                    $selected=$remove?null:($logo??$referenceDesign['logo']??null);
                    $prepared=[];
                    foreach(SystemCustomization::TEMPLATES as $kind=>$defaultSubject){
                        $query=$custom->scope($table,$edition)->where('template_key',$kind);
                        $version=(int)(clone $query)->max('version');
                        if($version!==(int)$versions[$kind])throw ValidationException::withMessages(['template_versions'=>'An email changed. Reload before publishing the design.']);
                        $prior=(clone $query)->where('status','published')->first()??($edition!==null?$custom->scope($table,null)->where('template_key',$kind)->where('status','published')->first():null);
                        $subject=$prior?->subject_template??$defaultSubject;
                        $old=$prior?EmailTemplateContent::read($kind,$subject,$prior->body_template):null;
                        $body=$old['body']??$prior?->body_template??'';
                        $encoded=EmailTemplateContent::encode($kind,$subject,$body,$v['sender'],$v['email_color']??'#032902',$v['email_header']??'',$v['email_footer']??'',$selected);
                        $prepared[]=['kind'=>$kind,'version'=>$version+1,'subject'=>$subject,'body'=>$encoded];
                    }
                }catch(ValidationException $error){throw $error;}catch(\Throwable){throw ValidationException::withMessages(['email_logo'=>'Check the email design and existing messages before publishing.']);}
                $now=now();
                foreach($prepared as $item){
                    $custom->scope($table,$edition)->where('template_key',$item['kind'])->where('status','published')->update(['status'=>'retired','retired_at'=>$now,'updated_at'=>$now]);
                    $id=DB::table($table)->insertGetId(['template_key'=>$item['kind'],'subject_template'=>$item['subject'],'body_template'=>$item['body'],'congress_edition_id'=>$edition,'version'=>$item['version'],'status'=>'published','created_by'=>$admin->id,'published_by'=>$admin->id,'published_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
                    DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'actor_type'=>'personnel','actor_user_id'=>$admin->id,'actor_role'=>'super_admin','congress_edition_id'=>$edition,'module'=>'configuration','action'=>'email_template.published','subject_type'=>'email_template_version','subject_id'=>(string)$id,'result'=>'success','reason'=>null,'metadata'=>json_encode(['edition_id'=>$edition,'kind'=>$item['kind'],'version'=>$item['version'],'shared_design'=>true],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
                }
                return;
            }
            if ($branding) {
                $prior=$custom->branding($edition);
                $public=SystemCustomization::publicContent($prior);
                foreach ($systemMedia as $key=>$value) { if ($value===null) unset($public[$key]); else $public[$key]=$value; }
                $data['public_content']=$public?json_encode($public,JSON_THROW_ON_ERROR):null;
            }
            if (!$branding && isset($v['sender'])) {
                $prior=(clone $scope)->where('status','published')->first()??($edition!==null?$custom->scope($table,null)->where('template_key',$v['kind'])->where('status','published')->first():null);
                try {
                    $old=$prior?EmailTemplateContent::read($v['kind'],$prior->subject_template,$prior->body_template):null;
                    $selected=$remove?null:($logo??$old['logo']??null);
                    $data['body_template']=EmailTemplateContent::encode($v['kind'],$v['subject'],$v['body']??'',$v['sender'],$v['email_color']??'#032902',$v['email_header']??'',$v['email_footer']??'',$selected);
                } catch (\Throwable) { throw ValidationException::withMessages(['email_logo'=>'Unable to preserve the current logo. Check the template or remove the logo.']); }
            }
            $now=now();
            (clone $scope)->where('status','published')->update(['status'=>'retired','retired_at'=>$now,'updated_at'=>$now]);
            $id=DB::table($table)->insertGetId($data+['congress_edition_id'=>$edition,'version'=>$latest+1,'status'=>'published','created_by'=>$admin->id,'published_by'=>$admin->id,'published_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'actor_type'=>'personnel','actor_user_id'=>$admin->id,'actor_role'=>'super_admin','congress_edition_id'=>$edition,'module'=>'configuration','action'=>$branding?'branding.published':'email_template.published','subject_type'=>$branding?'branding_version':'email_template_version','subject_id'=>(string)$id,'result'=>'success','reason'=>null,'metadata'=>json_encode(['edition_id'=>$edition,'kind'=>$v['kind'],'version'=>$latest+1],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
        });
        \App\Services\WorkspaceNotice::success($branding ? 'System appearance published.' : ($shared?'Email design published for all messages.':'Email message published.'));
        // Refresh the document so root semantic CSS changes immediately, not only on the next login.
        $destination=$target!==null?'/admin/congress-editions/'.$target.'/appearance':'/admin/system-customization';
        $from=$request->query('from_edition');
        if($target===null && is_string($from) && preg_match('/\A[1-9][0-9]{0,17}\z/D',$from) && DB::table('congress_editions')->where('id',$from)->whereIn('status',['draft','published'])->exists()) {
            $destination.='?from_edition='.$from;
        }
        return $request->header('X-Inertia') ? Inertia::location($destination) : redirect($destination,303);
    }
}
