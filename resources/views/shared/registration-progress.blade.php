<style>
.mrit-registration-progress-blade{display:grid;gap:8px;list-style:none;margin:1rem 0;padding:.8rem;border:1px solid var(--border,#d4ded1);border-radius:12px;font-size:.78rem;grid-template-columns:repeat(var(--steps),minmax(0,1fr))}
.mrit-registration-progress-blade li{display:flex;align-items:center;gap:.35rem;min-width:0;line-height:1.25;overflow-wrap:anywhere}
.mrit-registration-progress-blade li[aria-current=step]{color:var(--primary,#176d02);font-weight:700}
.mrit-registration-progress-blade span:first-child{display:grid;place-items:center;flex-shrink:0;width:1.7rem;height:1.7rem;border:1px solid var(--border,#d4ded1);border-radius:50%;background:var(--muted,#eff3ec)}
.mrit-registration-progress-blade .reached span:first-child{color:var(--primary-foreground,#fff);background:var(--primary,#176d02)}
@media(max-width:560px){.mrit-registration-progress-blade li{flex-direction:column;text-align:center}}
</style>
<ol class="mrit-registration-progress-blade" aria-label="Registration progress" style="--steps:{{ $internal?3:4 }}">
@foreach($internal?['Read policies','Registration details','Submitted']:['Read policies','Verify email','Registration details','Submitted'] as $index=>$label)
<li @if($index===$active) aria-current="step" @endif @class(['reached'=>$index<=$active])><span aria-hidden="true">{{ $index<$active?'✓':$index+1 }}</span><span>{{ $label }}</span></li>
@endforeach
</ol>
