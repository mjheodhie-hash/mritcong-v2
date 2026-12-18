// Actual ChoiceField server render: native control semantics, not an end-to-end click test.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
const file = path => readFileSync(new URL('../'+path, import.meta.url),'utf8');
const choice = file('resources/js/components/choice-field.tsx');
assert.match(choice,/if\(compact\|\|options\.length>6\)/);
assert.match(choice,/!hasEmptyOption&&<option value="" disabled>/);
const expected = {
  'components/record-list.tsx': 4,
  'pages/dashboard.tsx': 1,
  'pages/admin/registration-review.tsx': 3,
  'pages/admin/attendee-status.tsx': 2,
  'pages/admin/congress-report.tsx': 1,
};
for (const [path, count] of Object.entries(expected)) {
  assert.equal((file('resources/js/'+path).match(/<ChoiceField compact /g)||[]).length,count,path);
}
const welcome = file('resources/js/components/homepage.tsx');
assert.match(welcome,/id="participant-registration"/);
assert.match(welcome,/href="\/register\/individual"/);
assert.match(welcome,/href="\/register\/bulk"/);
assert.match(welcome,/Only confirmed congress attendees may register for competitions/);
assert.doesNotMatch(welcome,/A shared space for technology and collaboration/);
console.log('Phase 27 compact-control and public navigation source contracts passed.');
if (!process.argv.includes('--source-only')) {
  const require = createRequire(import.meta.url);
  const ts = require('typescript');
  const React = require('react');
  const {renderToStaticMarkup} = require('react-dom/server');
  const { outputText } = ts.transpileModule(choice,{
    compilerOptions:{module:ts.ModuleKind.CommonJS,jsx:ts.JsxEmit.ReactJSX,target:ts.ScriptTarget.ES2022}
  });
  const exports = {};
  new Function('require','exports',outputText)(require,exports);
  const Field = exports.default;
  const render = (props={})=>renderToStaticMarkup(React.createElement(Field,{label:'Status',value:'',options:[['','All'],['pending','Pending']],onChange:()=>{},...props}));
  const empty = html => html.match(/<option\b[^>]*\bvalue=""[^>]*>/g)||[];
  const many = [['','All'],...Array.from({length:7},(_,i)=>['s'+i,'Status '+i])];
  for(const props of [{compact:true},{options:many}]){
    const html=render(props);
    assert.match(html,/<select\b/);
    assert.equal(empty(html).length,1,'No duplicate empty option');
    assert.doesNotMatch(empty(html)[0],/\bdisabled(?:=""|\s|>)/,'All must be selectable');
    assert.match(empty(html)[0],/\bselected/,'All is selected by default');
  }
  const required=render({compact:true,required:true,options:[['pending','Pending'],['approved','Approved']]});
  assert.match(required,/<select\b[^>]*required/);
  assert.equal(empty(required).length,1);
  assert.match(empty(required)[0],/\bdisabled/);
  const selected=render({compact:true,value:'pending'});
  assert.match(selected,/<option\b(?=[^>]*value="pending")(?=[^>]*selected)[^>]*>/);
  assert.match(render({compact:true,disabled:true}),/<select\b[^>]*disabled/);
  const radio=render({required:true,value:'pending',options:[['pending','Pending'],['approved','Approved']]});
  assert.doesNotMatch(radio,/<select\b/);
  assert.equal((radio.match(/type="radio"/g)||[]).length,2);
  assert.match(radio,/<input\b(?=[^>]*value="pending")(?=[^>]*checked)[^>]*>/);
  console.log('Phase 27 React rendered native-control regression passed (compact, long, empty, required, selected, disabled, radio).');
}
