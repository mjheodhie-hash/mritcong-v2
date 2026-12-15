import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import ts from 'typescript';
const {outputText}=ts.transpileModule(readFileSync(new URL('../resources/js/lib/workflow-presentation.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.ESNext,target:ts.ScriptTarget.ES2022}});
const {cameraFailure,showNavigationItems,registrationStep,validContactNumber,previewNameSize}=await import('data:text/javascript;base64,'+Buffer.from(outputText).toString('base64'));
const cases=[
 ['blocked camera',()=>assert.match(cameraFailure('NotAllowedError'),/browser settings/)],
 ['security camera',()=>assert.match(cameraFailure('SecurityError'),/blocked/)],
 ['missing camera',()=>assert.match(cameraFailure('NotFoundError'),/Automatic selection/)],
 ['disconnected camera',()=>assert.match(cameraFailure('OverconstrainedError'),/Automatic selection/)],
 ['busy camera',()=>assert.match(cameraFailure('NotReadableError'),/Close other/)],
 ['aborted camera',()=>assert.match(cameraFailure('AbortError'),/busy/)],
 ['unknown camera error',()=>assert.match(cameraFailure('Other'),/upload/)],
 ['desktop icon navigation retains items',()=>assert.equal(showNavigationItems(true,false,false,false),true)],
 ['mobile is not desktop icon mode',()=>assert.equal(showNavigationItems(true,true,false,false),false)],
 ['current group stays open',()=>assert.equal(showNavigationItems(false,false,false,true),true)],
 ['expanded group stays open',()=>assert.equal(showNavigationItems(false,false,true,false),true)],
 ['inactive collapsed group hides items',()=>assert.equal(showNavigationItems(false,false,false,false),false)],
 ['public policies step',()=>assert.equal(registrationStep(0,false),0)],
 ['public details step',()=>assert.equal(registrationStep(1,false),2)],
 ['public submitted step',()=>assert.equal(registrationStep(2,false),3)],
 ['staff details step',()=>assert.equal(registrationStep(1,true),1)],
 ['staff submitted step',()=>assert.equal(registrationStep(2,true),2)],
 ['local phone',()=>assert.equal(validContactNumber('09123456789'),true)],
 ['international phone',()=>assert.equal(validContactNumber('+63 912 345 6789'),true)],
 ['landline',()=>assert.equal(validContactNumber('(043) 123-4567'),true)],
 ['malformed plus',()=>assert.equal(validContactNumber('0912+345678'),false)],
 ['too few digits',()=>assert.equal(validContactNumber('123-456'),false)],
 ['too long',()=>assert.equal(validContactNumber('1'.repeat(41)),false)],
 ['control character',()=>assert.equal(validContactNumber('1234567\n'),false)],
 ['short name preview',()=>assert.equal(previewNameSize('Maria',29,385),29)],
 ['long name preview',()=>assert.ok(previewNameSize('A'.repeat(100),29,385)<29)],
 ['empty name preview',()=>assert.ok(Number.isFinite(previewNameSize('',29,385)))],
];
for(const [name,check] of cases){check();console.log('PASS: '+name);}
console.log(`Workflow presentation regression: ${cases.length} cases passed. No live services used.`);
