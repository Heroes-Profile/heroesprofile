// The kind an arrow passes every row of ('all_hero': hero), or null for one that passes a single pick
export function everyKind(pass) {
  return pass?.startsWith('all_') ? pass.slice(4) : null;
}
