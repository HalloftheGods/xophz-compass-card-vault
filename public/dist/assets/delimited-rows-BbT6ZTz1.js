function R(t,f){const i=[];let e=[],r="",o=!1;const l=()=>{e.push(r.trim()),r=""},a=()=>{l();const s=e.some(n=>n.length>0);i.push(...s?[e]:[]),e=[]};for(let s=0;s<t.length;s++){const n=t[s],u=n==='"',p=u&&o&&t[s+1]==='"',h=!o&&n===f,d=!o&&n==="\r"&&t[s+1]===`
`,w=!o&&(n===`
`||n==="\r"),C=p?2:1,c=[[p,()=>{r+='"'}],[u,()=>{o=!o}],[h,l],[d,()=>{}],[w,a],[!0,()=>{r+=n}]].find(([m])=>m);c==null||c[1](),s+=C-1}return a(),i}export{R as p};
