// Only use dates associated with closing balances or a statement period.
// Issue dates, purchase dates and the previous balance are not closing dates.
const months='janvier fevrier mars avril mai juin juillet aout septembre octobre novembre decembre'.split(' ')
function dateToken(text){
 const m=text.match(/^(?:(20\d\d)-(\d\d)-(\d\d)|(\d{1,2})(?:\s*[/.-]\s*(\d{1,2})\s*[/.-]\s*|\s+([a-z]+)\s+)(20\d\d))\b/)
 if(!m)return ''
 const iso=[m[1]||m[7],m[2]||m[5]||String(months.indexOf(m[6])+1),m[3]||m[4]].map(v=>v.padStart(2,'0')).join('-')
 const date=new Date(iso+'T00:00:00Z')
 return Number.isFinite(+date)&&date.toISOString().startsWith(iso)?iso:''
}
export function period(lines,manual){
 const ends=new Set(), operations=new Set()
 for(const raw of lines){
  const line=raw.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase().replace(/\s+/g,' ').trim()
  const operation=dateToken(line)
  if(operation){operations.add(operation.slice(0,7));continue}
  const closing=line.match(/\b(?:nouveau solde|solde (?:final|de cloture|de fin)|date (?:de cloture|d.arrete)|arrete (?:au|le)|releve (?:arrete )?au)\s*(?:au|du|le)?\s*:?\s*(.*)/)
  const range=line.match(/(?:^|\b(?:arrete|periode|releve|operations|mouvements)\b.{0,45}?)du\s+\d.{0,30}?\s+au\s+(.+)/)
  const end=dateToken(closing?.[1]||range?.[1]||'')
  if(end)ends.add(end)
 }
 if(ends.size>1||operations.size>1)throw Error('Plusieurs périodes possibles dans le PDF.')
 const statementDate=[...ends][0]||''
 const month=statementDate.slice(0,7)||[...operations][0]||manual
 if(!month)throw Object.assign(Error('Mois indéterminé. Indiquez le mois du relevé puis relancez l’analyse.'),{code:'MONTH'})
 if(manual&&manual!==month)throw Error('Mois différent du relevé')
 return {month,statementDate}
}
