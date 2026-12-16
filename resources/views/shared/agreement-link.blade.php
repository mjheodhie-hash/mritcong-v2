<button type="button" id="{{ $dialogId }}-open" style="background:none;color:var(--primary,#176d02);border:0;text-decoration:underline;font:inherit;font-weight:600;padding:0;display:inline;min-height:0;cursor:pointer">Terms and Privacy Notice</button>
<dialog id="{{ $dialogId }}" aria-labelledby="{{ $dialogId }}-title" style="box-sizing:border-box;width:min(92vw,680px);max-height:85dvh;overflow:auto;border:1px solid var(--border,#d4ded1);border-radius:12px;background:var(--card,#fff);color:var(--foreground,#032902);padding:20px">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px"><h2 id="{{ $dialogId }}-title" style="margin:0">Terms and Privacy Notice</h2><button type="button" id="{{ $dialogId }}-close">Close</button></div>
    @php($seenAgreementContents=[])
    @foreach($documents as $document)
        @if(!in_array($document['content'],$seenAgreementContents,true))
            @php($seenAgreementContents[]=$document['content'])
            <h3>{{ $document['title'] }}</h3>
            <div style="white-space:pre-wrap;overflow-wrap:anywhere">{!! \App\Services\PolicyContent::html($document['content']) !!}</div>
        @endif
    @endforeach
</dialog>
<script>
(() => {
    const dialog=document.getElementById(@json($dialogId));
    const trigger=document.getElementById(@json($dialogId.'-open'));
    trigger.addEventListener('click',()=>dialog.showModal());
    document.getElementById(@json($dialogId.'-close')).addEventListener('click',()=>dialog.close());
    dialog.addEventListener('close',()=>trigger.focus());
})();
</script>
