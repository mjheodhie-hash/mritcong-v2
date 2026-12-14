<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $v=$request->validate(['search'=>'nullable|string|max:100','module'=>'nullable|string|max:100','edition'=>'nullable|integer|min:1','page'=>'nullable|integer|min:1']);
        $q=DB::table('audit_logs as a')->leftJoin('users as u','u.id','=','a.actor_user_id')->leftJoin('congress_editions as e','e.id','=','a.congress_edition_id');
        if(filled($v['module']??null))$q->where('a.module',$v['module']);
        if(filled($v['edition']??null))$q->where('a.congress_edition_id',$v['edition']);
        if(filled($v['search']??null)){$needle='%'.trim($v['search']).'%';$q->where(fn($w)=>$w->where('a.action','ilike',$needle)->orWhere('a.module','ilike',$needle)->orWhere('u.name','ilike',$needle));}
        // Never expose free-form reason, metadata, evidence, or raw snapshots to this UI.
        return Inertia::render('admin/audit-logs',['filters'=>['search'=>$v['search']??'','module'=>$v['module']??'','edition'=>(string)($v['edition']??'')],
            'modules'=>DB::table('audit_logs')->distinct()->orderBy('module')->pluck('module'),
            'editions'=>DB::table('congress_editions')->orderByDesc('congress_date')->get(['id','title']),
            'rows'=>$q->orderByDesc('a.occurred_at')->orderByDesc('a.id')->paginate(25,['a.id','a.occurred_at','a.action','a.module','a.actor_type','a.actor_role','a.result','a.subject_type','a.subject_id','u.name as actor','e.title as edition'])->withQueryString()]);
    }
}
