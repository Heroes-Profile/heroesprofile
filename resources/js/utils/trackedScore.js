// A tracked player's upvotes less downvotes
export const signed = score => (score > 0 ? '+' : '') + score.toLocaleString('en-US');
export const scoreColor = score => (score > 0 ? 'text-lteal' : (score < 0 ? 'text-lred' : 'text-subtext'));
