import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const source = new URL('../resources/js/lib/color-harmony.ts', import.meta.url);
let palette;
try {
    palette = await import(source.href);
} catch (error) {
    if (error.code !== 'ERR_UNKNOWN_FILE_EXTENSION' && error.code !== 'ERR_UNSUPPORTED_TYPESCRIPT_SYNTAX') throw error;
    const {default:ts} = await import('typescript');
    const {outputText}=ts.transpileModule(readFileSync(source,'utf8'),{compilerOptions:{module:ts.ModuleKind.ESNext,target:ts.ScriptTarget.ES2022}});
    palette=await import('data:text/javascript;base64,'+Buffer.from(outputText).toString('base64'));
}
const {harmonies,harmonyHues,hslHex,semanticPalette}=palette;
assert.equal(hslHex(0,100,50),'#FF0000');
assert.equal(hslHex(120,100,50),'#00FF00');
assert.equal(hslHex(240,100,50),'#0000FF');
assert.deepEqual(harmonyHues(350,'triadic'),[350,110,230]);
assert.deepEqual(harmonyHues(10,'complementary'),[10,190]);
assert.deepEqual(harmonyHues(0,'analogous'),[0,330,30]);
assert.deepEqual(harmonyHues(0,'square'),[0,90,180,270]);
function light(hex){
    const rgb=[1,3,5].map(i=>parseInt(hex.slice(i,i+2),16)/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4);
    return rgb[0]*.2126+rgb[1]*.7152+rgb[2]*.0722;
}
function contrast(a,b){const x=light(a),y=light(b);return (Math.max(x,y)+.05)/(Math.min(x,y)+.05);}
let count=0;
for(const mode of Object.keys(harmonies)) for(let h=0;h<360;h+=5) for(const sat of [0,25,50,75,100]) for(const l of [0,25,50,75,100]){
    const c=semanticPalette(h,sat,l,mode);
    for(const value of Object.values(c)) assert.match(value,/^#[0-9A-F]{6}$/);
    for(const key of ['surface_color','background_color','accent_color','muted_accent_color']){
        assert.ok(contrast(c[key],c.primary_color)>=4.5,JSON.stringify({mode,h,sat,l,key,c}));
        assert.ok(contrast(c[key],c.text_color)>=4.5);
        if(key!=='accent_color') assert.ok(contrast(c[key],'#4B5D4D')>=4.5);
    }
    assert.ok(contrast(c.primary_color,'#FFFFFF')>=7,JSON.stringify({mode,h,sat,l,c}));
    assert.ok(contrast(c.primary_color,'#D4E6CF')>=4.5);
    count++;
}
console.log('Color harmony: '+count+' generated palettes passed semantic contrast checks.');
