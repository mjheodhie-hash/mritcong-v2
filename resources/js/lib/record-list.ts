export type RecordSort = 'original' | 'asc' | 'desc';
export type RecordOptions<T> = { text: (row:T)=>string; name:(row:T)=>string; status?:(row:T)=>string };
export function visibleRecords<T>(rows:readonly T[], options:RecordOptions<T>, query:string, status:string, sort:RecordSort):T[] {
    const words=query.trim().toLocaleLowerCase().split(/\s+/).filter(Boolean);
    const result=rows.filter(row=>words.every(word=>options.text(row).toLocaleLowerCase().includes(word)) && (!status || options.status?.(row)===status));
    if(sort!=='original') result.sort((a,b)=>options.name(a).localeCompare(options.name(b),'en-PH',{sensitivity:'base',numeric:true})*(sort==='asc'?1:-1));
    return result;
}
export function selectableIds(rows:readonly {id:number;present:boolean}[]):number[] { return rows.filter(row=>!row.present).map(row=>row.id); }
