<?php

// The FAQ page lists these, and the help chat answers from them. Answers are HTML.

return [
    'categories' => [
        [
            'name' => 'Getting Started',
            'items' => [
                [
                    'q' => 'What is Heroes Profile?',
                    'a' => 'Heroes Profile is a community-built statistics site for Heroes of the Storm. We track player profiles, global hero win rates, talent builds, matchups, draft data, leaderboards, and much more — all based on replay files uploaded by the community. The site launched in June 2018 and is run by Zemill and Avadriel.',
                ],
                [
                    'q' => 'How do I find my player profile?',
                    'a' => 'Use the search bar at the top of the site and type in your BattleTag (e.g. <code>Zemill#1940</code>). Once found, you can view your match history, hero stats, MMR, maps, matchups, and more. Make sure you\'ve uploaded your replays first so your data appears.',
                ],
                [
                    'q' => 'Why are my games split across regions, and where are my NA (or EU) games?',
                    'a' => 'Each region has its own profile: NA, EU, KR and CN are separate Battle.net accounts, so games you play in each are counted on that region\'s profile. The last number in a profile link is the region: 1 is NA, 2 is EU, 3 is KR and 5 is CN, e.g. <a href="/Player/Zemill/67280/1" class="link-text">/Player/Zemill/67280/1</a> is NA. When you search your BattleTag and it is found in more than one region, the results list each one with its Region, games and latest game; pick the one you want. Only uploaded games appear, so if a region\'s games are missing, check the uploader is running when you play there.',
                ],
                [
                    'q' => 'How many games have I played this season?',
                    'a' => 'Open your profile and set the <strong>Season</strong> filter to the current season. The overview then shows your games, wins and win rate for that season, and <a href="/Player/Zemill/67280/1/Match/History" class="link-text">Match History</a> lists every one of those games. Only uploaded games are counted, so the total can be lower than what you played in game.',
                ],
                [
                    'q' => 'Is Heroes Profile free to use?',
                    'a' => 'Yes, Heroes Profile is completely free. We are supported by the community through <a href="https://www.patreon.com/heroesprofile" target="_blank" class="link-text">Patreon</a>. Patreon supporters receive an ad-free experience and special site flair.',
                ],
                [
                    'q' => 'How do I change the site\'s language?',
                    'a' => 'Click the globe in the top menu and pick a language: English, Deutsch, Español (España), Español (Latinoamérica), Français, Italiano, 한국어, Polski, Português (Brasil), Русский, 简体中文 or 繁體中文. If you are logged in, it is saved to your account; you can also change it under <strong>Language</strong> in <a href="/Profile/Settings" class="link-text">Settings</a>. Hero, map, talent and ability names come from the game itself, so they match what you see in Heroes of the Storm. The rest of the site is machine-translated and may have mistakes; the notice at the bottom of each page links to GitHub, where you can suggest a better translation.',
                ],
                [
                    'q' => 'Can I go back to the old design of the site?',
                    'a' => 'Yes. The <strong>Classic design</strong> link at the bottom of every page takes you to the site as it looked before the 2026 redesign, on old.heroesprofile.com. If you are logged in, set <strong>Design</strong> to Classic in <a href="/Profile/Settings" class="link-text">Settings</a> to always go there. <a href="/Redesign/2026" class="link-text">The 2026 Redesign</a> page shows what changed.',
                ],
                [
                    'q' => 'What can I change in my settings?',
                    'a' => 'Log in with Battle.net and open <a href="/Profile/Settings" class="link-text">Settings</a>:<ul class="list-disc list-inside mt-2 space-y-1"><li><strong>General</strong>: whether your profile is public or private, who sees your week day and time of day win rates, the site\'s language, and the design (new or classic).</li><li><strong>Global Pages</strong>: default game types, build type and whether advanced filters start open.</li><li><strong>Player Pages</strong>: match history style, default game type, how pages first load, and whether Custom games show.</li><li><strong>Talents</strong>: the Talent Builder and talent stats layouts and how the builder loads.</li><li>Patreon supporters can pick an avatar border and flair.</li><li><strong>Connections</strong>: link or remove your Patreon account.</li></ul>',
                ],
            ],
        ],
        [
            'name' => 'Uploading Replays',
            'items' => [
                [
                    'q' => 'How do I get my stats onto Heroes Profile?',
                    'a' => 'You need to upload your replay files. The easiest way is to download the <a href="https://github.com/Heroes-Profile/HeroesProfile.Uploader/releases/latest/download/HeroesProfileUploaderSetup.exe" class="link-text">Heroes Profile Uploader</a> which runs in the background and automatically uploads replays after each game. You can also <a href="/Upload" class="link-text">upload replays manually</a>. After uploading, wait 5–10 minutes for processing.',
                ],
                [
                    'q' => 'Is the Heroes Profile Uploader safe?',
                    'a' => 'Yes. The uploader is completely open source — you can review the full source code on GitHub: <a href="https://github.com/Heroes-Profile/HeroesProfile.Uploader" target="_blank" class="link-text">HeroesProfile.Uploader</a>. It does not contain ads, bloatware, or tracking beyond basic page analytics. If you prefer, you can upload replays manually instead.<br><br>The Windows and Mac installers are code-signed, and the Linux downloads come with signed checksums. If an antivirus tool or browser still flags a download, it is a false positive — you can verify this yourself by reviewing the open source code. If you\'re uncomfortable, use the <a href="/Upload" class="link-text">manual upload page</a> instead.',
                ],
                [
                    'q' => 'Why aren\'t all of my games showing up?',
                    'a' => 'Heroes Profile only contains games that have been uploaded to our system. If you haven\'t uploaded your replays, or only recently started uploading, older games won\'t appear. You can <a href="/Upload" class="link-text">upload past replay files manually</a>, or use the <a href="https://github.com/Heroes-Profile/HeroesProfile.Uploader/releases/latest/download/HeroesProfileUploaderSetup.exe" class="link-text">Heroes Profile Uploader</a> to auto-upload going forward. The uploader finds your replay files for you; on Windows, Heroes of the Storm keeps them in Documents\Heroes of the Storm\Accounts.',
                ],
                [
                    'q' => 'How do I get a link to a match to share it?',
                    'a' => '<ol class="list-decimal pl-6 my-2 space-y-1"><li><a href="/Upload" class="link-text">Upload the game</a>, if it isn\'t on the site yet, and give it 5–10 minutes to process.</li><li>Open <a href="/Player/Zemill/67280/1/Match/History" class="link-text">Match History</a> on your profile and find the match.</li><li>Click it to open its match page, then copy that page\'s address from your browser and share it. It looks like <code>heroesprofile.com/Match/Single/12345678</code>. If your browser only shows heroesprofile.com, tap or click the address bar to see the full address.</li></ol>If you use the Heroes Profile Uploader on your computer, it\'s quicker: each uploaded game shows its replay ID, and clicking the ID opens the match page directly.',
                ],
                [
                    'q' => 'Why isn\'t my profile up to date with my latest games?',
                    'a' => 'Your profile only shows games that have been uploaded. Check that the <a href="/Upload" class="link-text">Heroes Profile Uploader</a> is running while you play, since it uploads each replay after the game ends, then give new uploads 5–10 minutes to process. If the uploader wasn\'t running, upload the missing replays by hand on the <a href="/Upload" class="link-text">Upload page</a>. Your newest games are listed first in your profile\'s Match History. Player Analytics sections such as Coaching are built once a day, so new games show up there the day after they are processed.',
                ],
                [
                    'q' => 'Is a game\'s date and time when it started or when it ended?',
                    'a' => 'When it ended. The time shown for a game comes from its replay file, which Heroes of the Storm saves at the end of the game, so a 25 minute game that started at 8:00 shows as 8:25.',
                ],
                [
                    'q' => 'Can I upload old replays, and will that affect my MMR?',
                    'a' => 'Yes, you can upload old replays. However, the order you upload them does matter for MMR. MMR systems give larger adjustments early on as they try to place you where you belong. If you upload your recent (higher win rate) games before your older (lower win rate) games, your MMR may end up higher than if you uploaded them chronologically. For the most accurate MMR, upload all replays in the order they were played.',
                ],
                [
                    'q' => 'Does the uploader work on macOS or Linux?',
                    'a' => 'Yes. The uploader is one app for Windows, macOS and Linux. Downloads for each are on the <a href="/Upload" class="link-text">Upload page</a>, and <a href="/Upload/Uploader" class="link-text">the uploader page</a> covers what changed and how to move over from the old Windows uploader.',
                ],
                [
                    'q' => 'How do I make my profile private?',
                    'a' => 'Log in with your Battle.net account, go to <a href="/Profile/Settings" class="link-text">Profile Settings</a>, and set your Account Visibility to Private. Your profile page is then closed to everyone but you, and in other players\' games your hero and stats still show but your BattleTag is left blank.',
                ],
                [
                    'q' => 'Why is a player\'s name blank?',
                    'a' => 'Their account is hidden on Heroes Profile, for one of two reasons:<ul class="list-disc list-inside mt-2 space-y-1"><li>They made their profile private in their settings.</li><li>The account was banned from the site.</li></ul><p class="mt-2">Their games still count and their hero and stats still show, but wherever their BattleTag would appear (match pages, match history, Replay Search, the pre-match lobby) it is left blank, and their name doesn\'t link to a profile. They are also left out of leaderboards and Friends &amp; Foes lists. A private player still sees their own name when logged in.</p>',
                ],
            ],
        ],
        [
            // Each item has an id: the uploader's (i) buttons open /FAQ#{id}, so keep them as they are.
            'name' => 'Uploader Settings',
            'items' => [
                [
                    'id' => 'uploader-replay-folder',
                    'q' => 'Where does the uploader look for my replays?',
                    'a' => 'In the game\'s own replay folder, which it finds for you: on Windows <code>Documents\Heroes of the Storm\Accounts</code>, on macOS <code>~/Library/Application Support/Blizzard/Heroes of the Storm/Accounts</code>. Leave <strong>Replay folder</strong> in the uploader\'s Settings empty to use that. Fill it in only if the folder has moved, or to point at an Accounts folder somewhere else; <strong>Browse...</strong> picks one and <strong>Use default</strong> goes back. The line under the box says whether the folder was found.<br><br>On Linux the game runs under Wine or Proton, so set it to the prefix the game runs in (the folder that contains <code>drive_c</code>), a Steam <code>compatdata/&lt;appid&gt;</code> folder, or the Accounts folder itself.',
                ],
                [
                    'id' => 'uploader-prematch',
                    'q' => 'What does the uploader\'s Prematch Page option do?',
                    'a' => 'With <strong>Prematch Page</strong> ticked, the uploader opens a page in your browser as soon as a game\'s loading screen starts, showing all 10 players: their stats, most played heroes, MMR and more, so you know your teammates and opponents before the game begins. AI games don\'t open one. See <a href="/FAQ#prematch" class="link-text">What is the PreMatch feature?</a>',
                ],
                [
                    'id' => 'uploader-postmatch',
                    'q' => 'What does the uploader\'s Postmatch Page option do?',
                    'a' => 'With <strong>Postmatch Page</strong> ticked, the uploader opens the game\'s match page on Heroes Profile in your browser after each game: once the replay is uploaded, it waits up to a minute for the site to process it, then opens it. It only does this for a game that has just ended, so the old replays it uploads when it starts up don\'t each open a page.',
                ],
                [
                    'id' => 'uploader-twitch',
                    'q' => 'How do I turn on the Twitch extension in the uploader?',
                    'a' => '<ol class="list-decimal pl-6 my-2 space-y-1"><li>On your <a href="/Api/Account" class="link-text">API account page</a>, connect your Twitch channel and create an uploader key in the Twitch Extension section.</li><li>In the uploader\'s Settings, paste the key under <strong>Twitch Extension (Beta)</strong> and click <strong>Check key</strong>. <strong>Open Twitch settings</strong> takes you to that page.</li><li>Tick <strong>Twitch Extension</strong> on the uploader\'s main window. The line under it says whether it is connected.</li></ol>The uploader then sends your lobby, heroes and talents to the extension as you play. It is in beta. See <a href="/FAQ#twitch-extension" class="link-text">What is the Heroes Profile Twitch extension?</a>',
                ],
                [
                    'id' => 'uploader-webhook',
                    'q' => 'What is the uploader\'s Webhook setting?',
                    'a' => 'A webhook lets another program react to your games. Put a url under <strong>Webhook</strong> in the uploader\'s Settings, and whenever your prematch or postmatch page opens, the uploader sends it an HTTP POST with a small JSON payload: <code>event</code> (<code>prematch</code> or <code>postmatch</code>), <code>url</code> (the page), and <code>content</code> and <code>text</code> (a ready-to-post message).<br><br>Discord and Slack webhook urls work as they are, so your games can be announced in a channel without a bot. Since it is sent when those pages open, it needs the <strong>Prematch Page</strong> or <strong>Postmatch Page</strong> option ticked. Leave it empty to turn it off.',
                ],
                [
                    'id' => 'uploader-startup',
                    'q' => 'What do Start with Windows, Minimize to tray and Show in app menu do?',
                    'a' => '<ul class="list-disc list-inside mt-2 space-y-1"><li><strong>Start with Windows</strong> (<strong>Start on login</strong> on macOS and Linux) starts the uploader, minimized, when you log in, so every game is uploaded without you opening it.</li><li><strong>Minimize to tray</strong> (<strong>Minimize to menu bar</strong> on macOS) hides the window when you minimize it, leaving an icon in the system tray. Click the icon to open it again; its menu also has Show log and Quit.</li><li><strong>Show in app menu</strong> (Linux only) adds the uploader to your desktop\'s applications menu.</li></ul>',
                ],
                [
                    'id' => 'uploader-appearance',
                    'q' => 'What do the uploader\'s Theme, Design and Size settings change?',
                    'a' => 'Only how the uploader looks; uploading works the same with any of them.<ul class="list-disc list-inside mt-2 space-y-1"><li><strong>Theme</strong>: Light, Dark, or Follow system to match your computer\'s light or dark setting.</li><li><strong>Design</strong>: Default is laid out like the old Windows uploader. Lite is a compact layout with the less used buttons in a menu, designed by Azax for the Linux uploader.</li><li><strong>Size</strong>: draws the uploader at 0.5x to 2x, for small or high resolution screens.</li></ul>',
                ],
                [
                    'id' => 'uploader-buttons',
                    'q' => 'What do the uploader\'s buttons do?',
                    'a' => 'In the Lite design, everything but Settings is in the <strong>⋯</strong> menu at the top.<ul class="list-disc list-inside mt-2 space-y-1"><li><strong>Retry failed uploads</strong> shows up when some uploads failed, and tries them again now. They are also retried every time the uploader starts.</li><li><strong>Settings</strong>: replay folder, look, Twitch key, webhook and rank reading.</li><li><strong>Show log</strong> opens the folder with the uploader\'s log, which helps when reporting a problem.</li><li><strong>Report an issue</strong> opens the uploader\'s <a href="https://github.com/Heroes-Profile/HeroesProfile.Uploader/issues" target="_blank" class="link-text">GitHub issues</a>.</li><li><strong>Open replay folder</strong> opens the folder it uploads from.</li><li><strong>Check for update</strong> looks for a new version now. It also checks on its own, and shows a Restart now banner when one is ready.</li></ul>',
                ],
                [
                    'id' => 'uploader-rank-reading',
                    'q' => 'What are the uploader\'s Rank reading settings?',
                    'a' => 'They are only in the <strong>with rank reading</strong> version of the uploader, from the <a href="/Upload" class="link-text">Upload page</a>.<ul class="list-disc list-inside mt-2 space-y-1"><li><strong>Read ranks from the loading screen</strong> turns it on; it is off until you tick it. The uploader then reads each player\'s Storm League rank from the loading screen and sends it with the game\'s replay, so profiles show real ranks.</li><li><strong>Show Windows\' outline around the game while it\'s captured</strong> (Windows only): Windows 11 captures without its yellow outline unless this is ticked. Windows 10 always shows it.</li></ul>On macOS, allow the uploader under System Settings → Privacy &amp; Security → Screen Recording the first time it asks, then restart it. See <a href="/FAQ#real-rank" class="link-text">Can Heroes Profile show my real in-game rank?</a> and <a href="/Upload/Uploader#rank-reading" class="link-text">how rank reading works</a>.',
                ],
            ],
        ],
        [
            'name' => 'MMR & Rankings',
            'items' => [
                [
                    'q' => 'How does MMR work on Heroes Profile?',
                    'a' => 'Blizzard does not include MMR or rank data in replay files, so we cannot get your official in-game rank or MMR from a replay. Instead, we calculate our own MMR based on the wins and losses in your uploaded replays. This is an approximation — the more games you upload, the more accurate it becomes. Everyone starts a game mode at the same rating, so early MMR values have high uncertainty. The exception is Storm League, which <a href="/FAQ#storm-league-start" class="link-text">starts from your Hero League or Team League MMR</a>. Your real Storm League rank can be shown separately, read from the loading screen (see below).',
                ],
                [
                    'id' => 'storm-league-start',
                    'q' => 'Where does my Storm League MMR start from?',
                    'a' => 'From your Hero League or Team League MMR. Storm League replaced both, so your first Storm League game carries on from where you left off instead of starting over.<ul class="list-disc list-inside mt-2 space-y-1"><li>We use whichever of the two you played <strong>more games</strong> in, or Hero League if it\'s a tie. The two aren\'t added together.</li><li>If you played more than 100 games there, you keep the same MMR, but we treat it as a little less certain, so your first Storm League games move it more.</li><li>If you played neither, you start at the same rating as everyone else.</li><li>Hero, Role and Map MMR work the same way, each from your Hero League or Team League MMR on that hero, role or map.</li></ul><p class="mt-2">Only uploaded games count. This is Heroes Profile\'s own MMR, not your in-game rank.</p>',
                ],
                [
                    'q' => 'Where can I learn more about the math behind the MMR?',
                    'a' => 'Our MMR is built on TrueSkill, a rating system that tracks both a skill estimate and how certain it is about that estimate. For a thorough, readable walkthrough of how it works, see <a href="https://www.moserware.com/2010/03/computing-your-skill.html" target="_blank" class="link-text">Computing Your Skill</a> by Jeff Moser.',
                ],
                [
                    'q' => 'Why doesn\'t my Heroes Profile MMR match my in-game rank?',
                    'a' => 'Our MMR is an independent calculation based only on the replays uploaded to our system. It is not sourced from Blizzard\'s servers and does not reflect your official in-game ranking. The more games you upload, the closer it will converge to your actual skill level. If you\'re new to uploading, play more games and the value will stabilize. Your real in-game rank, when we have it, is shown in its own Storm League Rank section on your profile.',
                ],
                [
                    'id' => 'real-rank',
                    'q' => 'Can Heroes Profile show my real in-game rank?',
                    'a' => 'Yes, for Storm League. Ranks aren\'t in replay files, but the game shows every player\'s rank on the loading screen. The <strong>with rank reading</strong> version of the uploader (Windows, macOS or Linux) can read them from there:<ol class="list-decimal pl-6 my-2 space-y-1"><li>Install it from the <a href="/Upload" class="link-text">Replay Uploader</a> page.</li><li>In the uploader\'s Settings, turn on <strong>Read ranks from the loading screen</strong>. It\'s off until you do.</li><li>Play Storm League. Once a game\'s replay is uploaded, the ranks read from its loading screen are stored and shown in the Storm League Rank section of each player\'s profile.</li></ol>It only captures the game window, only during the loading screen, and only Storm League games are sent. A rank is only kept for a player who is in that game\'s replay, when the reader is confident the rank card is theirs, so you can also get a rank from someone else\'s games. Ranks are shown as read, with when they were last seen and in how many games, and can occasionally be wrong or out of date. <a href="/Upload/Uploader#rank-reading" class="link-text">How rank reading works</a>.',
                ],
                [
                    'q' => 'What do the league tiers on global stats pages represent?',
                    'a' => 'On global stats pages, league tiers (Bronze, Silver, Gold, Platinum, Diamond, Master) are based on our Heroes Profile MMR calculation. Players whose MMR falls in a certain range are grouped into that tier. We use the tier splits provided by Blizzard as a reference for where ranges should fall. This means roughly 12% of our players are in Bronze, matching Blizzard\'s intended distribution.',
                ],
                [
                    'q' => 'What are the league tier distributions on Heroes Profile?',
                    'a' => 'The league tiers on Heroes Profile are based on the following population distributions:<br><br><div style="display:inline-block;min-width:220px;border:1px solid rgba(255,255,255,0.15);border-radius:6px;overflow:hidden;font-size:0.875rem;"><div style="display:flex;background:rgba(255,255,255,0.1);font-weight:600;"><span style="flex:1;padding:8px 14px;">Tier</span><span style="width:120px;padding:8px 14px;text-align:right;">% of Players</span></div><div style="display:flex;border-top:1px solid rgba(255,255,255,0.1);"><span style="flex:1;padding:8px 14px;">Bronze</span><span style="width:120px;padding:8px 14px;text-align:right;">12%</span></div><div style="display:flex;border-top:1px solid rgba(255,255,255,0.1);"><span style="flex:1;padding:8px 14px;">Silver</span><span style="width:120px;padding:8px 14px;text-align:right;">23%</span></div><div style="display:flex;border-top:1px solid rgba(255,255,255,0.1);"><span style="flex:1;padding:8px 14px;">Gold</span><span style="width:120px;padding:8px 14px;text-align:right;">26%</span></div><div style="display:flex;border-top:1px solid rgba(255,255,255,0.1);"><span style="flex:1;padding:8px 14px;">Platinum</span><span style="width:120px;padding:8px 14px;text-align:right;">22%</span></div><div style="display:flex;border-top:1px solid rgba(255,255,255,0.1);"><span style="flex:1;padding:8px 14px;">Diamond</span><span style="width:120px;padding:8px 14px;text-align:right;">12%</span></div><div style="display:flex;border-top:1px solid rgba(255,255,255,0.1);"><span style="flex:1;padding:8px 14px;">Master</span><span style="width:120px;padding:8px 14px;text-align:right;">5%</span></div></div><br><br>These distributions are used to set the MMR thresholds for each tier, counting only players with more than 75 games (20 for Hero, Role and Map MMR). In global stats, a player with fewer than 50 games in that game type (10 on that hero or role, for HP Hero and Role Rank) is placed in Wood until the system has enough data to place them accurately.',
                ],
                [
                    'q' => 'Why are MMR recalculations done periodically?',
                    'a' => 'We periodically recalculate MMR across all uploaded games to improve accuracy. As our algorithms improve and more data is uploaded, recalculation gives all players a more accurate rating. We announce these recalculations when they happen — check our Reddit posts or GitHub for updates.',
                ],
                [
                    'id' => 'mmr-change-direction',
                    'q' => 'Why did my MMR go down after a win (or up after a loss)?',
                    'a' => 'Heroes Profile MMR is not an infinitely scaling metric — it\'s a measure of your skill relative to everyone else. If your MMR dropped after a win, it means the system detected you were playing against players with significantly lower MMR than yours. The algorithm sees a high-MMR player winning against low-MMR opponents and interprets that as a sign your current rating may be too high, so it nudges it down slightly. The reverse is also true — losing to much higher-MMR players can push your rating up. This is by design: the system is always trying to find the bracket you truly belong in, not just reward you for winning.',
                ],
                [
                    'q' => 'What is Player MMR?',
                    'a' => 'Player MMR is your overall rating in each game type, from every game you play in it. It is the MMR shown on your profile and used for the Player <a href="/Global/Leaderboard?type=Player" class="link-text">leaderboards</a>. Hero, Role and Map MMR are the same kind of rating, narrowed to one hero, role or map.',
                ],
                [
                    'q' => 'What is Role MMR?',
                    'a' => 'Role MMR is a rating for each role (Tank, Bruiser, Healer, Support, Melee Assassin and Ranged Assassin), in each game type. It comes from the games you play on heroes of that role, so it shows how you do as, say, a Tank compared with other players, whichever tank you pick. Find it on your <a href="/Player/Zemill/67280/1/MMR" class="link-text">MMR page</a> (pick Role and a role), in each match\'s HP MMR change, and on the Role <a href="/Global/Leaderboard?type=Role" class="link-text">leaderboards</a>. Like Hero MMR, each role starts from the same starting rating for everyone, not from your Player MMR (in Storm League, <a href="/FAQ#storm-league-start" class="link-text">from your Hero League or Team League MMR</a> in that role, if you have one), so it can sit below your Player MMR or in-game rank until you\'ve won enough games in that role.',
                ],
                [
                    'q' => 'What is Hero MMR?',
                    'a' => 'Hero MMR is a per-hero MMR rating. Instead of a single overall rating, you have a different MMR for each hero you play, rated from your games on that hero against the other players\' MMRs on the heroes they played. Being a high-level Storm League player doesn\'t automatically mean you have a high Hero MMR on a hero you rarely play.<br><br>Each hero\'s MMR starts from the same starting rating for everyone, not from your Player MMR (in Storm League, <a href="/FAQ#storm-league-start" class="link-text">from your Hero League or Team League MMR</a> on that hero, if you have one), and only rises as you win games on that hero. It is also cautious, staying lower until it has seen enough games to be sure. So on a hero you\'re newer to, or win about half your games on, your Hero MMR and its tier can sit well below your Player MMR or in-game rank. That\'s normal, not an error.',
                ],
                [
                    'q' => 'What is Map MMR?',
                    'a' => 'Map MMR is a rating for each map you play, in each game type, the same way Hero MMR is a rating for each hero. It shows how you do on that map compared with other players. Find it on your <a href="/Player/Zemill/67280/1/MMR?game_type=qm&map=Alterac+Pass" class="link-text">MMR page</a> (pick Map and a map), on your map pages, in each match\'s HP MMR change, and on the Map <a href="/Global/Leaderboard?type=Map&map=Alterac+Pass" class="link-text">leaderboards</a>. Replay Search can also filter by HP Map MMR and rank. Like Hero MMR, each map starts from the same starting rating for everyone, not from your Player MMR (in Storm League, <a href="/FAQ#storm-league-start" class="link-text">from your Hero League or Team League MMR</a> on that map, if you have one), so it can sit below your Player MMR or in-game rank until you\'ve won enough games on that map.',
                ],
            ],
        ],
        [
            'name' => 'Global Stats & Data',
            'items' => [
                [
                    'q' => 'How accurate is the data on Heroes Profile?',
                    'a' => 'The data is only as accurate as the number of replays uploaded to our system. We do not have access to every game played — only games where players have used our uploader or submitted replays manually. That said, we consistently have one of the largest replay databases in the community, with tens of millions of games.',
                ],
                [
                    'q' => 'Why are mirror matches excluded from matchup win rates?',
                    'a' => 'When a hero faces itself in a mirror match, the result is always one win and one loss for that hero in the same game. Including mirrors would always push the average win rate toward 50% for every hero, giving you no useful information. Excluding them lets the matchup data actually reflect meaningful competitive dynamics. They are left out by default; the <strong>Mirror Matches</strong> advanced filter on Matchups can include them.',
                ],
                [
                    'id' => 'hero-counters',
                    'q' => 'How do I find counters for a hero?',
                    'a' => 'Open the hero on <a href="/Global/Matchups" class="link-text">Matchups</a>, e.g. <a href="/Global/Matchups/Li-Ming" class="link-text">/Global/Matchups/Li-Ming</a>. <strong>Biggest threats</strong> shows the 5 heroes (40+ games) that lower its win rate the most. In the table, the Against them columns show the picked hero\'s win rate against each hero, so sort <strong>Win rate against</strong> lowest first, or its <strong>Difference</strong> most negative first: those heroes are its counters. Check <strong>Games against</strong> so a small sample doesn\'t mislead you. <a href="/Global/Matchups/Talents" class="link-text">Matchup Talents</a> then shows which talents to take into that matchup.',
                ],
                [
                    'q' => 'How does the HP Score on match pages work?',
                    'a' => 'The <strong>HP Score</strong> on Single Match pages ranks all 10 players in the game from best to worst on 11 stats: kills, assists, deaths, time spent dead, experience contribution, siege damage, healing, self healing, merc camp captures, watch tower captures and damage taken. Each player\'s score is the average of those ranks. It is a relative measure within that single game, not a global benchmark.',
                ],
                [
                    'q' => 'What do the time frame filters mean (major patch vs. minor patch)?',
                    'a' => 'Major patches on Heroes Profile generally align with hero releases or major reworks, when Blizzard changes the number after the first decimal (e.g. 2.44 → 2.45). Minor patches are the smaller balance updates inside a major patch. The Timeframes filter lists every build under its major and sub patch: tick a heading to take the whole patch, or tick single builds. See the <a href="/FAQ#patch-history" class="link-text">patch history</a> for what each patch changed.',
                ],
                [
                    'id' => 'hero-average-stats',
                    'q' => 'Can I see a hero\'s average in-game stats, like siege damage or hero damage?',
                    'a' => 'Yes. On <a href="/Global/Hero" class="link-text">Hero Stats</a>, click the sliders button next to <strong>Filter</strong> (Show advanced filters), open <strong>Stats</strong>, tick up to five stats, such as Siege Damage, Hero Damage or Healing, and click <strong>Filter</strong>. Each stat becomes its own column with every hero\'s average per game, and the top row is the average across all heroes. It works with any timeframe and with Party Size. <a href="/Global/Talents" class="link-text">Talents</a> has the same filter, per talent. "What do the stats mean?" explains each one.',
                ],
                [
                    'q' => 'Why is global data sometimes empty after a new patch?',
                    'a' => 'Right after Blizzard pushes a patch, there isn\'t enough uploaded data yet for that patch to display meaningful results. Broaden your timeframe filter to include multiple patches, or check back after a few days once more games have been uploaded.',
                ],
                [
                    'id' => 'win-chance',
                    'q' => 'What is "Win Chance" on talent builds, and how is it different from win rate?',
                    'a' => 'Win Chance is our calculated probability that a full talent build leads to a win, from level 1 through level 20. It is not a simple win rate. Because many games end before level 20, we cannot always see the complete build a player intended to take. We use backend logic to infer what build a player was heading toward based on the talents they did pick, and we factor in both games that reached level 20 and games that did not. This gives a more accurate picture of a build\'s overall viability than just counting wins in completed games. You can explore build Win Chance in the builds table on the <a href="/Global/Talents" class="link-text">Talents</a> page and in Top Builds on each hero\'s Hero Overview. The <a href="/Global/Talents/Builder" class="link-text">Talent Builder</a> shows plain win rate for the build you pick, not Win Chance.',
                ],
                [
                    'q' => 'What does the "Influence" stat mean?',
                    'a' => 'Influence is a value between -5000 and 5000 that measures how much a hero actually influences the outcome of games. It takes how far the hero\'s win rate is above or below 50% and multiplies it by how often the hero is picked in the games where it isn\'t banned. A hero with a high win rate that is rarely picked will have a lower influence score than a hero with a slightly lower win rate that is picked in most games — because the second hero is actually shaping more matches. Think of it as win rate weighted by relevance.',
                ],
                [
                    'q' => 'What does the ± number (Win Rate Confidence) mean?',
                    'a' => '<p>It is the 95% confidence range, in percentage points. A hero shown at 55% ±3 very likely has a true win rate between 52% and 58%. Fewer games mean a wider range, so a high win rate with a wide ± is far from certain.</p><p class="mt-2">It appears next to win rates on <a href="/Global/Hero" class="link-text">Hero Stats</a>, as the Confidence column for Win Chance in the builds table on <a href="/Global/Talents" class="link-text">Talents</a>, and as Win Rate Confidence in the <a href="/Drafter" class="link-text">Drafter</a> pop-ups.</p>',
                ],
                [
                    'q' => 'What is the difference between popularity, pick rate and ban rate?',
                    'a' => 'On <a href="/Global/Hero" class="link-text">Hero Stats</a>, pick rate is the share of games a hero was picked in and ban rate is the share they were banned in. Popularity adds the two together, so it counts every game where the hero was part of the draft. A hero can be very popular mostly from bans. Sort by pick rate to see how often they\'re actually played.',
                ],
                [
                    'q' => 'What are Early and Mid Ban Rate on Hero Stats?',
                    'a' => 'On <a href="/Global/Hero" class="link-text">Hero Stats</a>, Ban Rate is the share of games a hero was banned in. The <strong>Bans</strong> switch above the table (shown in table view when the game type includes Storm League and no Party Size is picked) changes it from <strong>Total</strong> to <strong>Early / Mid</strong>, which splits it by ban phase. <strong>Early Ban Rate</strong> is the first ban phase, the four bans before any picks. <strong>Mid Ban Rate</strong> is the second, the two bans in the middle of the draft. The split follows how the hero\'s bans fall across those draft slots, so Early and Mid always add up to its Ban Rate. Your choice is saved.',
                ],
                [
                    'id' => 'hero-pages',
                    'q' => 'Where can I see a hero\'s abilities, talents and base stats?',
                    'a' => 'The <a href="/Heroes" class="link-text">Heroes</a> page, also under Tools in the top menu, has a page for every hero, such as <a href="/Heroes/Abathur" class="link-text">Abathur</a>. It is built from the game files for the current patch and has three tabs: <strong>About</strong> (role, difficulty, description, ratings, base stats and lore), <strong>Abilities</strong> and <strong>Talents</strong>. Hover or tap an ability or talent icon for its full tooltip. The level slider scales health, attack damage and ability numbers to any level from 1 to 30, and the scaling numbers show their per-level rate, e.g. 62 (+4% per level). The buttons at the top of the page open that hero on the stats pages, such as Talent Stats and the Talent Builder, for win rates and builds.',
                ],
                [
                    'q' => 'What is the Talent Builder?',
                    'a' => 'The <a href="/Global/Talents/Builder" class="link-text">Talent Builder</a> lets you pick talents level by level and see the games played and win rate for exactly that combination, the most played next talents, and replays that used the build. It shows one build at a time, and its win rate is plain win rate, not Win Chance.',
                ],
                [
                    'q' => 'Why does a build show a different number of games on Talents and in the Talent Builder?',
                    'a' => 'They count games differently. The builds table on <a href="/Global/Talents" class="link-text">Talents</a> uses the Win Chance count: games that reached level 20 on exactly that build, plus a share of games with the same level 1–10 talents that ended before level 20, based on how often players on that path went on to take the build\'s later talents. The <a href="/Global/Talents/Builder" class="link-text">Talent Builder</a> counts only games where the player took every talent you picked, so with a full build it counts only games that reached level 20 on it. That\'s why Talents usually shows more games. Make sure the filters (timeframe, game type, rank and party size) match on both pages too.',
                ],
                [
                    'q' => 'Can I see how a hero has done over every patch?',
                    'a' => '<p>Yes, on the hero\'s Hero Overview, e.g. <a href="/Global/Hero/Valla" class="link-text">/Global/Hero/Valla</a>. Hover <strong>Hero Stats</strong> in the menu and pick a hero, or use the hero picker at the top of the page. It covers every uploaded replay since 2014, mirror matches left out, and adds new games every hour.</p>'
                        .'<ul class="list-disc pl-6 my-2 flex flex-col gap-1">'
                        .'<li><strong>All-Time</strong> and <strong>Latest Patch</strong> cards: win rate, games, best and worst patch, pick and ban rate.</li>'
                        .'<li>A <strong>per-patch chart</strong> of win rate, pick rate, ban rate or popularity. Group it by Major, Major Sub or Minor Patch, drag the bar under it to zoom, and see where the Beta, Launch and 2.0 began.</li>'
                        .'<li><strong>Average Stats</strong>: per-game averages over every patch for 38 stats, each charted per patch. Replays only recorded these from patch 0.16 (February 2016), so earlier patches show a gap.</li>'
                        .'<li><strong>Pick &amp; ban order</strong> and <strong>Party Size</strong> over every patch. Older replays didn\'t store bans, draft order or party, so those only count the games that have them.</li>'
                        .'<li><strong>Top Builds</strong> since launch with Win Chance. Builds with talents no longer in the game are hidden until you tick Show old talents.</li>'
                        .'<li>The best and worst <strong>maps</strong>, <strong>teammates</strong> and <strong>opponents</strong> over every patch.</li>'
                        .'</ul><p>Filter by Game Type, Region and, optionally, <strong>Timeframes</strong> to narrow it to a range of patches. For the current patch only, use <a href="/Global/Hero" class="link-text">Hero Stats</a>, <a href="/Global/Talents" class="link-text">Talents</a> and the other Global pages.</p>',
                ],
                [
                    'q' => 'Which hero is the best right now?',
                    'a' => 'Open <a href="/Global/Hero" class="link-text">Hero Stats</a>. It lists every hero\'s win rate, popularity and pick rate for the newest build (ban rate too when the game type includes Storm League), with a Tier List you can open at the top. Sort by <strong>Win Rate</strong> and check games played, since a hero with few games can look better than it is. The <strong>Game Type</strong> and <strong>Player Rank</strong> filters (HP rank, or real Storm League rank with the In-Game switch) show what is strongest in Storm League or at your rank. For the best talents and builds on a hero, see <a href="/Global/Talents" class="link-text">Talents</a>.',
                ],
                [
                    'q' => 'What is the best build for a hero?',
                    'a' => 'Open the hero on <a href="/Global/Talents" class="link-text">Talents</a>, e.g. <a href="/Global/Talents/Valla" class="link-text">/Global/Talents/Valla</a>. It defaults to the newest build. The builds table lists complete level 1 to 20 builds, highest <strong>Win Chance</strong> first; check games played, since a build with few games can look better than it is. The <strong>Build type</strong> dropdown above the table switches between the most played builds (Popular), the HP Algorithm builds, and builds that each take a different talent at a chosen level (Unique Lvl 1 to 20). The talent table above it shows each talent\'s win rate on its own, which isn\'t the same as a full build. To test a combination of your own, use the <a href="/Global/Talents/Builder" class="link-text">Talent Builder</a>.',
                ],
            ],
        ],
        [
            'name' => 'Filters',
            'items' => [
                [
                    'q' => 'How do the filters work?',
                    'a' => 'Change any filters you want, then click <strong>Filter</strong> to reload the page with them. On most global stats pages, the sliders button next to <strong>Filter</strong> (Show advanced filters) opens more, such as Stat Filter, Hero Level, HP Hero Rank, HP Role Rank, HP Map Rank and Mirror Matches; Hero Stats adds Party Size and Talent Build Type, Party adds Team One and Team Two Party, and Compositions adds Minimum Games. Leaderboards, Matchup Talents and Hero Overview have no advanced filters. Global stats pages save your filters in the page link, so you can share or bookmark a filtered page. On mobile, tap <strong>Show Filters</strong> to open them.',
                ],
                [
                    'q' => 'What does the Timeframes filter do?',
                    'a' => 'Timeframes picks which patches the data comes from. Builds are listed under their major patch and sub patch: tick a heading to take the whole patch, or tick single builds. It defaults to the newest build, and you can pick builds from up to two major patches at a time, or any number once you log in with Battle.net. See <a href="/FAQ#patch-history" class="link-text">patch history</a> for what each patch changed.',
                ],
                [
                    'q' => 'What does the Game Type filter do?',
                    'a' => 'Game Type limits the data to the game modes you pick. Global stats and profile pages offer every mode: Quick Match, Unranked Draft, Hero League, Team League, Storm League and ARAM. Match History can show Custom games too.',
                ],
                [
                    'q' => 'What does the Stats filter do?',
                    'a' => 'On <a href="/Global/Hero" class="link-text">Hero Stats</a> and <a href="/Global/Talents" class="link-text">Talents</a>, Stats adds up to five in-game stats to the table, each as its own column showing the average per game, next to win rate. It is under the advanced filters (the sliders button next to Filter) and, like the other filters, takes effect when you click Filter. The step-by-step is under "Can I see a hero\'s average in-game stats" and each stat is explained under "What do the stats mean?", both in Global Stats &amp; Data.',
                ],
                [
                    'q' => 'What do the stats mean?',
                    'a' => 'The stats come from each game\'s end-of-game score screen. On Hero Stats and Talents each one is the average per game.<ul class="list-disc pl-6 my-2 flex flex-col gap-1"><li><strong>Kills</strong>: Final hits on enemy heroes.</li><li><strong>Assists</strong>: Takedowns where someone else landed the final hit.</li><li><strong>Takedowns</strong>: Kills plus assists.</li><li><strong>Deaths</strong>: Times the hero died.</li><li><strong>Highest Kill Streak</strong>: The most kills in a row without dying.</li><li><strong>Multikill</strong>: The most kills in one quick burst (a double, triple and so on).</li><li><strong>Vengeance</strong>: Kills on an enemy hero who had just killed an ally.</li><li><strong>Escapes</strong>: Times the hero got away alive while low on health or caught outnumbered. The game decides these itself.</li><li><strong>Outnumbered Deaths</strong>: Deaths while the enemy had more heroes in the fight.</li><li><strong>Time Spent Dead</strong>: Seconds spent dead.</li><li><strong>Hero Damage</strong>: Damage dealt to enemy heroes.</li><li><strong>Physical Damage / Spell Damage</strong>: Damage from basic attacks and from abilities, to every kind of unit, not only heroes.</li><li><strong>Siege Damage</strong>: Damage to structures, minions and summons together.</li><li><strong>Minion Damage</strong>: Damage to minions, captured mercenaries included.</li><li><strong>Lane Merc. Damage</strong>: Damage to mercenary camps before they are captured.</li><li><strong>Summon Damage</strong>: Damage to summoned units, such as Zagara\'s or Nazeebo\'s.</li><li><strong>Damage Taken</strong>: Damage the hero took.</li><li><strong>Healing</strong>: Healing done to allies.</li><li><strong>Self Healing</strong>: Healing the hero did to itself.</li><li><strong>Clutch Heals</strong>: Heals on allies who were close to dying.</li><li><strong>Protection Allies</strong>: Damage stopped by shields and other protection given to allies.</li><li><strong>Stunning / Rooting / Silencing Enemies</strong>: Seconds of stun (sleeps included), root or silence put on enemy heroes.</li><li><strong>Teamfight Hero Damage / Healing / Damage Taken / Escapes</strong>: The same stats, counted only during team fights.</li><li><strong>Experience Contribution</strong>: Experience the hero earned for the team.</li><li><strong>Merc Camp Captures</strong>: Mercenary camps captured.</li><li><strong>Watch Tower Captures</strong>: Watch towers held.</li><li><strong>Town Kills</strong>: Forts and keeps destroyed.</li><li><strong>Regen Globes</strong>: Regeneration globes picked up.</li><li><strong>Game Time</strong>: How long the games lasted.</li></ul>',
                ],
                [
                    'q' => 'What do the Regions and Map filters do?',
                    'a' => '<strong>Regions</strong> limits the data to games played in NA, EU, KR or CN. <strong>Map</strong> limits it to games on the maps you pick.',
                ],
                [
                    'q' => 'What do the Heroes and Role filters do?',
                    'a' => 'They limit the data to a hero or a role. On Match History you can pick several heroes and several roles. On <a href="/Match/Search" class="link-text">Replay Search</a> you can pick several heroes and choose <strong>OR</strong> (games with any of them) or <strong>AND</strong> (games with all of them).',
                ],
                [
                    'q' => 'What do the HP Player Rank, HP Hero Rank, HP Role Rank and HP Map Rank filters do?',
                    'a' => 'They filter by skill using Heroes Profile\'s own MMR: the player\'s overall MMR, their MMR on that specific hero, their MMR on that hero\'s role, or their MMR on the map the game was played on. The tiers mirror the in-game ones but use our formula, so they won\'t match in-game ranks. The MMR &amp; Rankings section explains how our MMR works. On Hero Stats, Talents and Draft Stats the player one is called <strong>Player Rank</strong> and sits with the main filters, with an HP / In-Game switch.',
                ],
                [
                    'q' => 'What is the HP / In-Game switch on Player Rank?',
                    'a' => 'On Hero Stats, Talents and Draft Stats, Player Rank can use either Heroes Profile MMR tiers (HP) or the Storm League rank Blizzard shows on the loading screen (In-Game). To see a hero\'s win rate in an in-game league, like Silver, switch it to In-Game, pick the league and click Filter. In-game rank is read by players using the Heroes Profile uploader\'s opt-in rank reader, and each player counts in the rank they had going into that game. Only players whose rank was read count, so sample sizes are smaller, and only patches since the rank reader started are listed in Timeframes.',
                ],
                [
                    'q' => 'What does the Hero Level filter do?',
                    'a' => 'Hero Level only includes players who had that hero at the levels you pick, from 1-5 up to 100+. Use it to see how a hero does in experienced hands.',
                ],
                [
                    'q' => 'What does the Mirror Matches filter do?',
                    'a' => 'It decides whether games with the same hero on both teams count. It defaults to Exclude, because a hero playing itself always adds one win and one loss, pulling its win rate toward 50%.',
                ],
                [
                    'q' => 'What does the Party Size filter do?',
                    'a' => 'Party Size limits the data to players who queued Solo, as a Duo, Trio or Quad, or as a 5-Stack. On the <a href="/Global/Party" class="link-text">Party</a> page, <strong>Team One Party</strong> and <strong>Team Two Party</strong> pick each team\'s whole makeup instead, from 5 Solo to a 5-Stack.',
                ],
                [
                    'q' => 'What does the Minimum Games filter do?',
                    'a' => 'It hides rows with fewer games than the number you pick, so small samples don\'t crowd the top of the table.',
                ],
                [
                    'q' => 'What do Build type and Talent Build Type do?',
                    'a' => 'On the <a href="/Global/Talents" class="link-text">Talents</a> page, the <strong>Build type</strong> dropdown above the Talent builds table picks which builds are listed; Hero Stats has the same choice as <strong>Talent Build Type</strong> under its advanced filters. Only builds that reached level 20 count.<ul class="list-disc pl-6 mt-2 flex flex-col gap-1"><li><strong>Popular</strong>: the most played builds.</li><li><strong>HP Algorithm</strong>: the most played builds, but only one per combination of level 1, 4 and 7 talents, so you see different early-game paths.</li><li><strong>Unique Lvl X</strong>: the most played build for each different talent at that level.</li></ul>',
                ],
                [
                    'q' => 'What do the Season and date filters do?',
                    'a' => '<strong>Season</strong> limits the data to games in the seasons you pick, grouped by year. On profile pages you can pick several. The <strong>date range</strong> filter limits it to games played between the dates you choose.',
                ],
                [
                    'q' => 'What do the Leaderboard Type and League filters do?',
                    'a' => 'On the <a href="/Global/Leaderboard" class="link-text">Leaderboards</a>, Leaderboard Type switches between Player, Hero, Role, Map, Match Prediction and SL Rank boards. SL Rank lists in-game Storm League ranks and adds a League picker.',
                ],
                [
                    'q' => 'What filters does Replay Search have?',
                    'a' => '<a href="/Match/Search" class="link-text">Replay Search</a> adds a few of its own: <strong>Patch</strong>, a <strong>date range</strong>, <strong>Esports</strong> (search one esports league\'s games instead), <strong>Players</strong>, which only finds games with those BattleTags in them, and under the advanced filters, ranges and ranks on <strong>HP Player, Hero, Role and Map MMR</strong>. Match History has a similar <strong>Friend or Foe Player</strong> search.',
                ],
                [
                    'q' => 'What filters do the esports pages have?',
                    'a' => 'Esports pages have filters for that league instead, such as Season, Division, Team or Tournament, depending on what the league tracks.',
                ],
            ],
        ],
        [
            'name' => 'Site Features',
            'items' => [
                [
                    'id' => 'prematch',
                    'q' => 'What is the PreMatch feature?',
                    'a' => 'PreMatch is a feature built into the <a href="https://github.com/Heroes-Profile/HeroesProfile.Uploader/releases/latest/download/HeroesProfileUploaderSetup.exe" class="link-text">Heroes Profile Uploader</a>. When enabled, it opens a browser page during the loading screen of a match showing information about all 10 players in your game — their stats, most-played heroes, MMR, and more. This helps you understand your teammates and opponents before the match starts.',
                ],
                [
                    'q' => 'What is the Friends & Foes page?',
                    'a' => 'The Friends &amp; Foes page on your player profile shows your win rate when playing <em>with</em> or <em>against</em> specific players. For example, see <a href="/Player/Zemill/67280/1/FriendFoe" class="link-text">this Friends &amp; Foes page</a>. Upload your replays and check the Friends &amp; Foes section of your own profile to see yours.',
                ],
                [
                    'q' => 'What is the Awards page?',
                    'a' => 'The Awards page on your player profile shows how often you earn each end of match award, such as MVP, Painbringer or Main Healer, as a percentage of your games. For example, see <a href="/Player/Zemill/67280/1/Awards" class="link-text">this Awards page</a>. Click an award to list every game where you earned it. Awards are only counted for games played after Heroes Profile began tracking them, so very old replays are not included. Every award and what it is given for is listed under <a href="/FAQ#awards" class="link-text">Match Awards</a> on the FAQ page.',
                ],
                [
                    'q' => 'Can I download a replay file?',
                    'a' => 'Yes. Open the game\'s match page, from Match History, Replay Search or any match list, and click <strong>Download Replay</strong> next to the map and game length. Match History and Replay Search rows also have a download icon. You need to be logged in with Battle.net, and the button is not shown on mobile. You can download up to 100 replays a day, which resets at midnight UTC. Replay files are kept for a limited time, so very old games may not have the button.',
                ],
                [
                    'q' => 'Can I download esports replays?',
                    'a' => 'For some leagues. On a <a href="/Esports/CCL" class="link-text">CCL</a> or <a href="/Esports/Other" class="link-text">HGC and More</a> match page, click <strong>Download Replay</strong> next to the map and game length, the same as any other match: you need to be logged in with Battle.net, and the button is not shown on mobile. NGS, Masters Clash, Heroes International and Nut Cup replays can\'t be downloaded from Heroes Profile.',
                ],
                [
                    'q' => 'What is Replay Search and how do I use it?',
                    'a' => '<a href="/Match/Search" class="link-text">Replay Search</a> finds recent games uploaded to Heroes Profile. Pick your filters, press Filter, and each result links to its full match page.<p class="mt-2"><b>What it searches</b></p><ul class="list-disc list-inside mt-1 space-y-1"><li>Games played in the current and previous season, newest first.</li><li>Quick Match, Storm League and ARAM. Unranked Draft, Hero League and Team League have no games in that window.</li><li>Results come 100 at a time. Going to the next page with the page bar loads older games.</li></ul><p class="mt-2"><b>Filters</b></p><ul class="list-disc list-inside mt-1 space-y-1"><li><b>Game Type, Regions, Map, Patch, From/To Date</b>: narrow to those games. Patch only lists patches from the search window.</li><li><b>Esports</b>: search one esports league\'s games instead; game type, patch, MMR and rank filters are greyed out then.</li><li><b>Heroes</b>: pick one or more. With several, the <b>OR / AND</b> switch chooses between games with any of them or games with every one of them, on either team.</li><li><b>Players</b>: type a BattleTag and press <b>Find Player</b>. If several accounts match, choose the right one. Private profiles cannot be searched for. With several players, <b>OR / AND</b> works the same way as heroes.</li></ul><p class="mt-2"><b>Advanced Filters</b></p><ul class="list-disc list-inside mt-1 space-y-1"><li><b>HP Player, Hero, Role and Map MMR</b> minimum and maximum, using the rating each player had in that game.</li><li><b>HP Player, Hero, Role and Map Rank</b> (Bronze to Master). Ranks use the current league boundaries for each game type. HP Hero Rank appears once you pick a hero, since each hero has its own boundaries.</li><li>Every MMR and rank filter must hold for the <em>same</em> player. With no heroes picked, that can be anyone in the game. With heroes on OR, it is the player on one of those heroes. With heroes on AND, the player on every chosen hero has to meet them.</li></ul><p class="mt-2"><b>Why does it say "Keep Searching"?</b></p><p class="mt-1">Rare combinations, like several heroes all at Master, can take a long time to find. Replay Search looks through a few seconds\' worth of games at a time, shows what it found so far and how far back it has searched, and lets you press <b>Keep Searching</b> to continue. "No replays match those filters" only appears once the whole search window has been checked.</p><p class="mt-2"><b>Limits</b></p><p class="mt-1">To keep the site fast for everyone, searches are limited to 10 per minute, and each further page loaded or Keep Searching counts as one. If you hit the limit, wait a minute and try again.</p>',
                ],
                [
                    'q' => 'What does the Party page on my profile show?',
                    'a' => 'The Party page, e.g. <a href="/Player/Zemill/67280/1/Party" class="link-text">/Player/Zemill/67280/1/Party</a>, shows your win rates by your team\'s party size, a summary, and <strong>Party Matchups</strong>: your team\'s party makeup against the enemy\'s, such as a Duo plus 3 solo players against a 5-Stack. You can filter it by hero, map, game type, season and dates. The players you party with, and how those games go, are on Friends &amp; Foes.',
                ],
                [
                    'id' => 'twitch-extension',
                    'q' => 'What is the Heroes Profile Twitch extension?',
                    'a' => 'It shows a streamer\'s viewers everyone in their game: both teams on the side of the map they play, each player\'s hero, win rate and account level, and talents as they are picked, with a build code to copy into the in-game chat. A player\'s name opens their Heroes Profile page. It is in beta and not fully real time, so talent picks can lag behind the game.<p class="mt-2"><b>Watching:</b> open a channel from <a href="/Twitch" class="link-text">Streamers on Twitch</a>, move your mouse over the video and click the Heroes Profile icon on the right edge of the player. On the Twitch mobile app, swipe from the chat to the extensions panel. "Waiting for the next game" is normal until the streamer is in a lobby; streamers can add a delay of up to 15 minutes, and nothing shows if they aren\'t running the uploader.</p><p class="mt-2"><b>Streaming:</b> every channel gets the first month free, and it is included with any <a href="/Api" class="link-text">API plan</a>; set it up on your <a href="/Api/Account" class="link-text">API account page</a>. Being listed on the streamer page means following the <a href="/Twitch/Guidelines" class="link-text">Streamer Code of Conduct</a>.</p>',
                ],
                [
                    'q' => 'How do community polls work?',
                    'a' => 'Now and then we run a poll, linked from the site when it is open. Voting needs a Battle.net login, one vote per account. Some polls let you pick one option, others as many as you like, and you can add a comment that only Heroes Profile sees. You can change your vote until the poll closes. The results show after you vote, or to everyone once the poll closes.',
                ],
                [
                    'q' => 'What are Randomize Me, Auto Battler and Activity Graphs?',
                    'a' => 'They are under Tools in the top menu:<ul class="list-disc list-inside mt-2 space-y-1"><li><a href="/Tools/RandomizeMe" class="link-text">Randomize Me</a> picks a random hero with a real talent build, plus a random map, region and game type. Reroll any of them.</li><li><a href="/Tools/AutoBattler" class="link-text">Auto Battler</a> builds two AI teams of five heroes with full talent builds; download the AI build files and watch them play in the Veteran Introduction.</li><li><a href="/Tools/Activity" class="link-text">Activity Graphs</a> show unique players per month from uploaded replays, back to 2014.</li></ul>',
                ],
                [
                    'q' => 'What is the Match Prediction Game?',
                    'a' => 'The Match Prediction Game lets you look at a draft and try to predict which team will win before seeing the result. It\'s a fun way to test your game knowledge and see how your predictions compare to the actual outcome.',
                ],
                [
                    'q' => 'Does Heroes Profile have esports, tournament, series or league stats?',
                    'a' => 'Yes. <a href="/Esports" class="link-text">Community Esports</a> in the top menu covers community leagues and tournaments: NGS (Nexus Gaming Series), CCL (Community Clash League), Masters Clash, Heroes International, Nut Cup, and HGC and More, which holds past tournaments and series such as HGC. Most have their own teams, players, matches, and hero and talent stats; Nut Cup has hero and talent stats only. Heroes International covers both the main event and the Nations Cup.',
                ],
                [
                    'q' => 'What is the Heroes Profile Drafter?',
                    'a' => 'The <a href="/Drafter" class="link-text">Heroes Profile Drafter</a> is a drafting tool that uses Heroes Profile win rate data to help you evaluate compositions during the draft phase. It is not intended to be a perfect predictor — use it to supplement your draft knowledge and investigate how compositions perform. See the Drafter section below for how it works.',
                ],
                [
                    'q' => 'Can I copy a talent build from the site into the game?',
                    'a' => 'Yes. On the Talents page, the Single Match page, and several other places around the site, talent builds have a build code with a copy icon. Clicking it copies the code, like <code>[T1121113,Abathur]</code>; paste it into the in-game chat to share the build or follow it.',
                ],
                [
                    'q' => 'What is "Marked by the Void"?',
                    'a' => 'It\'s the flair from the Xal\'atath takeover event. Players who found her eye hidden on the site earned the Mark of the Void, a void eye shown with their name. The event is over, but the flair is permanent. The <a href="/Event/Xalatath" class="link-text">Xal\'atath Event Recap</a> has the final totals, including how many players earned it, plus the top players and your own contribution.',
                ],
                [
                    'q' => 'How does the help assistant work?',
                    'a' => 'The help assistant in the bottom-left corner runs on Claude Haiku 5.5, an AI model made by Anthropic. It answers from this FAQ and the list of site pages, plus a daily snapshot of the main stats pages in their default view (latest patch, Storm League, all ranks). Snapshot pages are picked by matching words in your question; there is no vector search, and it can\'t look anything up live, so it can\'t see your stats or any filtered view. For those it links you to the page. It needs a Battle.net login and allows 20 questions a day, 25 for Patreon supporters.',
                ],
            ],
        ],
        [
            'name' => 'Player Analytics',
            'items' => [
                [
                    'q' => 'How do I get Player Analytics?',
                    'a' => '<a href="/Analytics" class="link-text">Player Analytics</a> is in alpha. Every Battle.net account can start a free 7-day trial from the Analytics page; it starts when you press the button, and each new stage of development (alpha, beta and on) comes with a new free trial. Without a subscription, trial or not, Analytics covers your newest 100 games. You can also <a href="/Analytics/Sample" class="link-text">see a sample</a> first. To keep it after the trial, either subscribe on <a href="https://www.patreon.com/heroesprofile" target="_blank" class="link-text">Patreon</a> at any tier and link it to your Heroes Profile account, or hold any paid <a href="/Api" class="link-text">API plan</a> and link your Battle.net account on your <a href="/Api/Account#analytics" class="link-text">API account page</a>. Your games are analysed whether or not you subscribe, so everything is there as soon as you do.',
                ],
                [
                    'q' => 'How do I watch a game in the replay viewer?',
                    'a' => 'Click <strong>Watch Replay</strong> on a game\'s match page, or the watch icon on a game in Match History or Replay Search. You need to be logged in with Battle.net, and it works for season games (from 2 October 2026). A game nobody has processed yet is processed when you open it, which takes about a minute and counts toward your free Analytics processing. Anyone can try the <a href="/Analytics/Sample/Match/Single" class="link-text">sample game</a> without logging in.',
                ],
                [
                    'q' => 'What do the Coaching stats in Player Analytics mean?',
                    'a' => 'The <strong>Coaching</strong> tab of <a href="/Analytics" class="link-text">Player Analytics</a> looks for habits across your processed games. A fight is 2 or more deaths close together.<ul class="list-disc list-inside mt-2 space-y-1"><li><strong>Overstaying lost fights</strong>: you died after your team was already losing the fight by 2 or more deaths.</li><li><strong>Missing fights your team lost</strong>: your team lost a fight while you were nowhere near.</li><li><strong>Missing costly lost fights</strong>: the same, but the enemy then took an objective, camp or structure because of it.</li><li><strong>Objective presence</strong>: how many of your team\'s camp captures and enemy structure kills you were there for.</li><li><strong>Fights a talent tier down</strong>: fights you joined while the enemy had reached level 10 or 20 and your team hadn\'t.</li><li><strong>Caught first</strong>: you were the first to die when a fight broke out.</li><li><strong>Picked off alone</strong>: you died on your own, with no other death within 15 seconds.</li><li><strong>Fight presence</strong>: how many of your team\'s fights you were in or near.</li><li><strong>Walking without mounting</strong>: how much of your travel between fights you walked instead of mounting. Heroes without a mount are skipped.</li><li><strong>Camp duty</strong>: on heroes that are good at taking camps, how often you were at your team\'s camp captures, compared with other players of that hero.</li><li><strong>Dying to the same hero again</strong>: your 3rd and later deaths in a game to the same enemy hero in a duel or small gank.</li><li><strong>Not adapting to a losing matchup</strong>: a hero killed you twice in the first 8 minutes, and you died to them again within 5 minutes.</li><li><strong>Caught at a bush</strong>: you were the first or only death of a fight right next to a bush, usually from walking into it without vision.</li><li><strong>Time to first heroic</strong>: how long after picking your heroic you first used it.</li></ul>',
                ],
                [
                    'q' => 'What is Coaching in Player Analytics?',
                    'a' => '<strong>Coaching</strong> is an experimental tab of <a href="/Analytics" class="link-text">Player Analytics</a>. It looks for 14 habits (signals) in your processed games, like dying after a fight is already lost or walking without mounting, and compares your rate with other players under the same filters. It sums up what to work on, shows your last game signal by signal, tracks whether you are improving, and lists every signal with recent examples you can watch in the replay viewer.',
                ],
                [
                    'q' => 'What do the Signal ratings (High, Medium, Low) in Coaching mean?',
                    'a' => 'The Signal rating says how strongly a habit goes with winning or losing across all players, not how you are doing. It is re-checked nightly against three tests: the habit is linked to win rate once deaths per game are accounted for; it changes win rate by 3 or more points when it happens in the first 10 minutes, in games that were equally close on deaths at that point; and players do it consistently from game to game. <strong>High</strong> passes all three, <strong>Medium</strong> one of the first two, and <strong>Low</strong> neither yet. Click a signal in the All signals table to see the numbers behind its rating.',
                ],
                [
                    'q' => 'What does "Your sample" mean in Coaching?',
                    'a' => 'How many of your games back your number for that signal: <strong>High</strong> is 30 or more games, <strong>Medium</strong> 10 to 29, <strong>Low</strong> under 10. Some signals only count certain games, such as maps with bushes, games on heroes with a mount, or heroes that are strong at taking camps, so your sample can differ from signal to signal. Process more games, or widen your filters, to raise it.',
                ],
                [
                    'q' => 'Why isn\'t my latest game in Coaching?',
                    'a' => 'Coaching is rebuilt once a day from your processed games, so a game you just played shows up the day after it is processed. If newer games are still waiting, the Your last game section says how many and when to check back. If there is no coaching data at all for your filters yet, check back after the next nightly build.',
                ],
                [
                    'q' => 'How do "Your last game" and "Are you improving?" work in Coaching?',
                    'a' => '<strong>Your last game</strong> breaks your most recent game under your filters down signal by signal, next to your usual (your average over up to 200 earlier games, which needs at least 5) and the global median. A value only counts as Better or Worse when it is further from your usual than your games normally vary; otherwise it is Typical.<br><br><strong>Are you improving?</strong> compares your average over your last 3 or 5 games with your earlier games, for each signal rated Medium or High. It needs at least 8 or 10 processed games. Improving or Worse only shows when the change is bigger than your usual swing; anything smaller is About the same, because a few games are mostly noise. Click a signal for a chart of up to your last 20 games.',
                ],
                [
                    'q' => 'What are Global median and Standing in Coaching?',
                    'a' => 'The <strong>Global median</strong> is the middle player in the global sample under your filters: half of players are above it, half below. <strong>Standing</strong> is where you rank among those players, taking into account which way is better for that signal (fewer deaths, more presence). Its bar runs from worse on the left to better on the right, with the median marked in the middle. Click a signal to see exactly who you are compared with.',
                ],
                [
                    'q' => 'How does Coaching decide what I should work on?',
                    'a' => 'The summary at the top of the Coaching tab focuses on signals that are rated Medium or High and where most players do better than you. Those are marked "(working on)" in Are you improving?. Click any signal in the All signals table for recent examples; each one links into the replay viewer at that moment, so you can watch what happened.',
                ],
                [
                    'q' => 'What do "global" and "your usual" mean in Player Analytics?',
                    'a' => '<strong>Global</strong>, the grey second number on each stat box, comes from every game under the same filters while the season is young, then from a fixed sample of about 150,000 of them as it grows. Every game is analysed whoever played it, so global isn\'t tilted towards Analytics users. <strong>Your usual</strong>, shown when you look at one match, is your other games on the same hero, on any map and game mode. Lines like "more than most players" appear when you are more than 3 above or below global (3 percentage points for percentages); anything closer reads "about the same as most players". Percentages show one decimal, other numbers two, and "-" means no data.',
                ],
                [
                    'q' => 'How does processing games for Player Analytics work?',
                    'a' => 'There is nothing to press: every season game (from 2 October 2026) is analysed when it is uploaded. Without a subscription, Analytics covers your newest 100 games. Coaching, Sessions, Positioning and Objectives & Bosses take a game in a minute or two after the rest of Analytics (a ⚠ next to Analyze marks a game they don\'t have yet). Signal ratings and the other figures built from every player\'s games are rebuilt daily at 06:00 UTC.',
                ],
                [
                    'q' => 'What do the numbers on the Analytics Deaths tab mean?',
                    'a' => '<ul class="list-disc list-inside space-y-1"><li><strong>Deathless Games</strong>: the share of your games with 0 deaths.</li><li><strong>First Death</strong>: the average game time of your first death, in games where you died.</li><li><strong>On Enemy Half</strong>: the share of your deaths closer to the enemy base than to yours. Each base is placed where that team\'s heroes first appear (spawn).</li><li><strong>Ganked</strong>: 1-2 enemy heroes got the kill. <strong>Teamfight</strong>: 3 or more. <strong>No hero killer</strong>: minions, towers, mercenaries or bosses.</li><li><strong>Behind / Even / Ahead</strong>: your team\'s level against the enemy\'s when you died.</li><li><strong>Who kills you</strong>: kill credit includes assists, so one death in a 5-hero fight counts for all five. The tables list the top 15 heroes and top 10 players.</li></ul>Pick a map tile to see where you die on that map; it only changes this tab, not your filters.',
                ],
                [
                    'q' => 'What do the numbers on the Analytics Map & Positions tab mean?',
                    'a' => 'A replay records your hero\'s real position only every several seconds, plus death spots and regen globe pickups. <strong>Where you stand</strong> uses those real positions (brighter = more time there); <strong>Where you click</strong> shows the spots you sent your hero to with move and ability orders, at most one per second. <ul class="list-disc list-inside mt-2 space-y-1"><li><strong>Left / Right Base</strong>: the share of your positions from games you started in the left or right base. Each side has its own heatmap; <strong>As Team 1 / Team 2</strong> shows instead when the side can\'t be told.</li><li><strong>Positions recorded / Clicks recorded</strong>: how many real and clicked points there are on that map.</li><li><strong>Lane split / Most Time In</strong>: the share of your real positions in the top, middle and bottom third of the map. The thirds are equal bands between the highest and lowest structure or camp, so they are a rough guide, not real lane paths.</li></ul>',
                ],
                [
                    'q' => 'What do the numbers on the Analytics Positioning tab mean?',
                    'a' => 'Positioning uses real positions and only counts <strong>open time</strong>: not in a fight (from 10 seconds before its first death to 5 seconds after its last), not at base (within 22 units of either core), and not the first minute. Early is up to 10:00, Mid 10-20 minutes, Late 20:00 on.<ul class="list-disc list-inside mt-2 space-y-1"><li><strong>Lane Time</strong>: open time within 8 units of a lane\'s minion path. <strong>At camps</strong>: within 10 units of a camp.</li><li><strong>Laning Alone</strong>: lane time with no teammate within 15 units.</li><li><strong>How far up the lane</strong>: 0 at your core, 1 at the enemy\'s. <strong>Lane time past the middle</strong> is lane time on the enemy side of 0.5.</li><li><strong>Main lane</strong>: the lane you spent the most lane time in. <strong>Lane changes per 10 min</strong>: how often your next lane position was in a different lane.</li><li><strong>Front / Back of your team</strong>: your position along the line between the two teams in the 10 seconds before a fight (2+ deaths no more than 15 seconds apart). Needs 3+ teammates there. <strong>Arrived late</strong>: you got within 25 units only after it started.</li><li><strong>Front Deaths / 10 Min</strong>: times you were your team\'s furthest-forward death in a fight your team lost by 2 or more.</li><li><strong>Objective Arrival</strong>: how many seconds before your team\'s camp capture or structure kill you were first within 30 units, for the ones you were at.</li><li><strong>Enemy camps contested</strong>: the share of the enemy\'s camp captures you were within 30 units of.</li></ul>',
                ],
                [
                    'q' => 'What do the numbers on the Analytics Objectives & Bosses tab mean?',
                    'a' => 'For each boss capture, it looks at where you were in the 20 seconds before: <strong>At the take</strong> (within 15 units of the boss), <strong>Dead</strong> (died in the minute before), <strong>On the map objective</strong>, <strong>Defending a lane</strong> on your own half, or <strong>Elsewhere</strong>.<ul class="list-disc list-inside mt-2 space-y-1"><li><strong>At Your Boss Takes</strong>: the share of your team\'s boss takes you were at.</li><li><strong>Missed Boss Takes</strong>: only Elsewhere counts as missed; dead, on the objective or defending a lane do not.</li><li><strong>Enemy Bosses Contested</strong>: the share of the enemy\'s boss takes you were at.</li><li><strong>Bosses / Game, Yours - Theirs</strong>: the average number of boss takes per game by your team and by the enemy.</li><li><strong>Contested</strong>: you were within 20 units of a map objective while it was up. <strong>Defending</strong>: within 25 units of the enemy\'s pushing objective (Immortal, Dragon Knight, Garden Terror, Punisher...). <strong>Escorting</strong>: the same for your team\'s.</li></ul>Only maps with a boss have boss takes, and map objectives need games processed after they were added; older games can be updated from the notice at the top. Globally, players who were elsewhere at a boss take win slightly more often, so missing one is not a mistake on its own.',
                ],
                [
                    'q' => 'What do the numbers on the Analytics Timelines & Objectives tab mean?',
                    'a' => '<ul class="list-disc list-inside space-y-1"><li><strong>First to 10</strong>: the share of games where your team reached level 10 before the enemy (the same second doesn\'t count). <strong>First-10 / First-20 Win %</strong> is your win rate in those games.</li><li><strong>Ahead to 10 / 20</strong>: how long your team had that level before the enemy, on average; a minus means the enemy usually got there first.</li><li><strong>Comeback Win %</strong>: your win rate in games where your team was behind in level at 15 minutes.</li><li><strong>Lead at 15 Min</strong>: your team\'s level minus the enemy\'s at 15 minutes, on average.</li><li><strong>Objective Win %</strong>: your win rate in games where your team got the first map objective.</li><li><strong>Team XP sources</strong>: where your team\'s experience came from. <strong>Passive</strong> is the XP every team gains automatically over time.</li><li><strong>Participation</strong>: the share of your team\'s hero kills you got a kill or assist on. <strong>Solo Kills</strong>: you were the only hero credited.</li></ul>',
                ],
                [
                    'q' => 'What do the numbers on the Analytics Activity tab mean?',
                    'a' => 'Activity comes from the orders saved in replays; replays don\'t record auto-attack hits.<ul class="list-disc list-inside mt-2 space-y-1"><li><strong>Orders/Min</strong>: an order is anything with an ability attached: ability keys, attack, stop, mount, hearth. Plain move clicks are not counted.</li><li><strong>Lvl 10 / Lvl 20 Talent</strong>: the average game time you clicked that talent, which can be later than when your team reached the level.</li><li><strong>Presses vs Casts</strong>: every press counts, even on cooldown. Presses within 2 seconds of each other count as one cast, and so does a press before 60% of a known cooldown has passed. Abilities with cooldown resets can be undercounted.</li><li><strong>Games used in</strong>: the share of your games on that hero where you pressed it at least once. <strong>First use</strong>: the average game time of your first press.</li><li><strong>Slot tags</strong> (Basic, Trait, Heroic, Active, Mount, Hearth) say where the ability sits; tags like Dragon Knight, Triglav Protector or Molten Core, and names like Vehicle Attack, are map vehicles and talents that give a new ability. <strong>Stop / Hold</strong> and <strong>Taunt / Dance</strong> are the game\'s general commands.</li></ul>An ability\'s chart line stops once fewer than 5 of your games were still running at that minute.',
                ],
                [
                    'q' => 'What do the numbers on the Analytics Sessions tab mean?',
                    'a' => 'A <strong>session</strong> is a run of games with no break over 30 minutes between one game ending and the next starting. Sessions are built from all your processed games, so unprocessed games in between can merge or split them.<ul class="list-disc list-inside mt-2 space-y-1"><li><strong>Games per Session</strong>: counts every game in those sessions, including games outside your filters.</li><li><strong>Win Rate After a Win / After a Loss</strong>: games whose previous game in the same session was a win or a loss. A low after-a-loss rate can be a sign of tilt.</li><li><strong>Time dead</strong>: the share of the game you spent dead.</li><li><strong>Do you play worse the longer you play?</strong> compares games 1-2 with game 4 and later, once each side has 10+ games. It calls it worse if win rate or presence drops 5+ points, time dead rises 2+ points, deaths rise 15%+, or overstaying and caught-first rise 20%+.</li><li><strong>DC</strong>: a player who left more than 30 seconds before the end, even if they came back. A game can count in more than one DC box.</li></ul>When you play uses your browser\'s time zone. There is no global comparison on this tab.',
                ],
                [
                    'q' => 'What do the numbers on the Analytics Party tab mean?',
                    'a' => '<ul class="list-disc list-inside space-y-1"><li><strong>Team party size</strong>: a team\'s biggest party, so a Duo plus 3 solo players is a Duo. <strong>Your party size</strong> is the party you queued in.</li><li><strong>Facing a party</strong>: the enemy\'s biggest party was 3 or more and bigger than yours.</li><li><strong>Party advantage</strong>: the enemy\'s biggest party minus your team\'s; +3 is a 5-Stack against your Duo.</li><li><strong>pts</strong>: percentage points (55% vs 50% is +5 pts).</li><li><strong>How teams beat bigger parties</strong>: compares global teams that won and lost against a bigger party of 3+. <strong>Difference</strong> is relative (winners dying 30% less is +30%). <strong>Confidence</strong> is High at a 20%+ gap with 300+ teams on each side, Medium at 10%+ with 100+, Low for anything less. The behaviours are the ones on the Coaching tab.</li></ul>Games where any party size is unknown are left out. This shows what goes with winning, not what causes it.',
                ],
                [
                    'q' => 'What is the Analytics Match History tab?',
                    'a' => 'Every season game processed for Analytics that matches your filters; every other tab is worked out from exactly these games. <strong>Analyze</strong> opens every Analytics section for that one match, compared with your usual on that hero; <strong>Watch</strong> opens it in the replay viewer; <strong>Process</strong> analyses a game that hasn\'t been yet. <strong>Pending</strong> in the Player MMR column means the MMR for that game hasn\'t been calculated yet.',
                ],
                [
                    'q' => 'What do the symbols and events in the replay viewer mean?',
                    'a' => 'Positions between the replay\'s exact updates are estimates. <strong>Follow move orders</strong> (the default, and the more accurate) walks heroes toward where they were sent; <strong>Smooth</strong> glides them between exact positions. Playback starts at 4x; Space plays or pauses and the arrow keys skip 5 seconds.<ul class="list-disc list-inside mt-2 space-y-1"><li>A red number over a portrait in the top bar is seconds until respawn; the small icon in its corner is their level 10 heroic.</li><li>On the map: an X in the victim\'s team colour with dashed lines to the killers is a hero death; small coloured dots are minion deaths; expanding rings are pings; orange rings are merc camps (flashing in a team colour when just taken); a faded icon with a dashed yellow ring is an objective about to spawn; the white box is the selected player\'s camera.</li><li>A letter under a portrait says which body it is (Olaf/Baleog/Erik, Chen\'s Storm/Earth/Fire, D.Va Mech/Pilot, a Samuro mirror image or a clone). A green hat shows the ally Abathur\'s Symbiote is riding.</li><li>Triple, quadruple and quintuple takedowns are by one hero with no more than 10 seconds between them. "Lost N heroes in a fight" is 3 or more deaths of one team within 10 seconds of each other; <strong>Ace</strong> is all five.</li><li><strong>Exp. Lead</strong> and "took the XP lead" come from the team XP totals the replay records.</li></ul>',
                ],
                [
                    'q' => 'How do win chance and "How each player played" work in the replay viewer?',
                    'a' => '<strong>Win chance</strong> is each team\'s chance to win at that moment, from team levels, XP, forts and keeps destroyed, heroes dead right now and takedowns. It is a model retrained nightly on past games, and stays 50/50 until the gates open. The announcer calls a <strong>big swing</strong> when it moves 12+ points within 20 seconds, a new favourite once they have led by 3+ points for 10 seconds, and "Why" lists what favours the leading team most.<br><br><strong>How each player played</strong> (Player Analytics access) rates each player from 0 to 100 against the same hero on the same map with the same result: wins against wins, losses against losses. 50 is typical, 90 is better than 9 in 10. Each area weights its numbers by how much they go with winning on that hero, and Overall is the average of the areas. <strong>Winners usually</strong> is the middle half of that hero\'s wins on the map. A rating is blank when the number doesn\'t go with winning on that hero or there aren\'t enough games; with too few games on that map it compares with every map. Games under 5 minutes aren\'t rated.',
                ],
            ],
        ],
        [
            'name' => 'Drafter',
            'items' => [
                [
                    'q' => 'How do I use the Drafter?',
                    'a' => '<p>The Drafter is not a perfect predictor of a draft. It was built to investigate and gauge compositions, so use it to supplement your own draft knowledge.</p><ol class="list-decimal pl-6 mt-2 flex flex-col gap-2"><li>Open the <a href="/Drafter" class="link-text">Drafter</a> and choose your filters. Drafter data is Storm League only, from the latest five patches. Narrow filters can leave only a small number of games, so keep an eye on Games Played, Games Banned and Win Rate Confidence in the hero pop-ups.</li><li>Your team is on the left and the enemy team on the right. Your team picks first; press <strong>Swap sides</strong> if the enemy has first pick, to match your in-game draft.</li><li>Suggestions load straight away for the current ban or pick, best first. The top three are shown in the <strong>Suggested bans</strong> or <strong>Suggested picks</strong> strip and glow gold on the board. The tabs rank them by <strong>HP Value</strong>, <strong>Win Rate</strong>, <strong>Influence</strong> or <strong>Draft Pick Order</strong>, and you can sort the board A–Z instead. Hover a hero to see its stats.</li><li>Click a hero to ban or pick it. The Drafter moves between the teams automatically as the draft goes on. Click an earlier step in the draft bar to go back to it, or press <strong>Reset draft</strong> to start over.</li></ol><p class="mt-2">The search box and role tabs narrow the heroes shown without changing their order. Set your filters before you start: they lock once the first ban or pick is made, and unlock when you reset the draft.</p><p class="mt-2">Tick <strong>No data</strong> to walk through a draft with every hero listed and no suggestions.</p><p class="mt-2">The Drafter is best used on a computer. It works on mobile, but there is a lot of information to show.</p>',
                ],
                [
                    'q' => 'How does the Drafter suggest bans?',
                    'a' => '<p><strong>Bans 1 to 4</strong> start from the most banned heroes for your filters, scaled by how often each hero is banned at that specific position among the first four ban slots (its <em>Draft Order Pick Rate</em>).</p><p class="mt-2">For example, say the most banned heroes are D.Va (200 bans), Imperius (150), Chromie (76) and Orphea (25), and at the current position D.Va is banned 5% of the time, Imperius 20%, Chromie 57% and Orphea 2%. Scaling each by its rate gives Chromie 43.3, Imperius 30, D.Va 10 and Orphea 0.5, so the order changes a lot depending on who tends to be banned at that point in the draft.</p><p class="mt-2"><strong>Bans 5 and 6</strong> don\'t use ban counts. They use the opposing team\'s composition, the same way as picks 3 to 10, to find its next likely pick and suggest banning it.</p>',
                ],
                [
                    'q' => 'How does the Drafter suggest picks?',
                    'a' => '<p><strong>Picks 1 and 2</strong> use each hero\'s Influence scaled by its Draft Order Pick Rate. Influence combines win rate with how often a hero is picked or banned.</p><p class="mt-2"><strong>Picks 3 to 10</strong> use composition data scaled by Draft Order Pick Rate. From the roles a team has already picked, the Drafter finds the most played composition containing those roles, then suggests the most played heroes in that composition for the roles still open.</p><p class="mt-2">For example, if the most popular composition is Tank, Bruiser, Healer, Ranged Assassin, Ranged Assassin and a team first picks Orphea, heroes like Diablo, D.Va, Brightwing, Li-Ming and Greymane will be near the top. If the team then picks The Lost Vikings, the Drafter looks for popular compositions that include a Support and a Ranged Assassin instead. This continues until the draft is done.</p>',
                ],
                [
                    'q' => 'What is Draft Order Pick Rate?',
                    'a' => '<p>It is how often a hero was taken at the current position, out of the times it was taken in the same part of the draft:</p><ul class="list-disc pl-6 my-2 flex flex-col gap-1"><li><strong>Bans 1 to 4</strong>: out of the first four ban slots.</li><li><strong>Picks 1 and 2</strong>: out of the pick positions only, leaving out the two mid-draft bans.</li><li><strong>Picks 3 to 10 and bans 5 and 6</strong>: out of every position from the first pick on.</li></ul><p>For example, if Li-Ming was taken 1,000 times across the pick positions and 150 of those were the very first pick, her rate at the first pick is 15%.</p><p class="mt-2">Every hero has its own split, and the Drafter uses it to scale each hero\'s HP Draft Value to the current point in the draft. Heroes usually taken early rise to the top early and drop later. For example, Li-Ming tends to show up as a strong early pick, while Tychus takes over near the end of the draft.</p>',
                ],
                [
                    'id' => 'drafter-stats',
                    'q' => 'What do the stats in the Drafter pop-ups mean?',
                    'a' => '<ul class="list-disc pl-6 flex flex-col gap-2"><li><strong>HP Draft Value</strong>: the value heroes are ordered by. It is calculated differently for bans and picks, as described above, and scaled so the top score at this step is 100. From pick 3 on, a hero already picked can hold the top score, so the best one left may be lower.</li><li><strong>Games / Games Banned</strong>: the number of games the hero was played in or, on ban steps, an estimate of the games it was banned in, worked back from its ban rate.</li><li><strong>Influence</strong>: a value from -5000 to 5000 showing a hero\'s relative power. <code>round((Wins / Games Played - 0.5) * Adjusted Pick Rate * 10000)</code>, where Adjusted Pick Rate is <code>(Games Played / Total Games * 100) / (100 - Ban Rate)</code>.</li><li><strong>Ban Rate</strong> (ban steps only): <code>Games Banned / Total Games * 100</code>.</li><li><strong>Win Rate</strong>: <code>Wins / Games Played</code>.</li><li><strong>Win Rate Confidence</strong> (the same ± shown on Hero Stats): add or subtract this from the win rate to get a range for the hero\'s true win rate. <code>1.96 * sqrt((Win Rate * (1 - Win Rate)) / Games Played)</code>.</li><li><strong>Draft Pick Order Rate</strong>: the hero\'s Draft Order Pick Rate at the current position.</li></ul>',
                ],
                [
                    'q' => 'What do the Drafter filters do?',
                    'a' => '<ul class="list-disc pl-6 flex flex-col gap-2"><li><strong>Timeframes</strong>: which of the latest five patches to include.</li><li><strong>Region</strong>: only include games from the selected regions.</li><li><strong>Hero Level</strong>: only include games where players were the selected hero levels, for example only drafts where every player was hero level 40 to 60.</li><li><strong>Map</strong>: only include games on one map.</li><li><strong>Player Rank, Hero Rank, Role Rank and Map Rank</strong>: filter by skill using Heroes Profile\'s own MMR on the player overall, on the specific hero, on the role, or on the map. The tiers mirror the in-game ones but are calculated with our formula, so they will not match in-game ranks.</li></ul>',
                ],
            ],
        ],
        [
            'name' => 'Leaderboards',
            'items' => [
                [
                    'q' => 'What are the requirements to appear on the leaderboard?',
                    'a' => 'To be eligible for a leaderboard, you must meet all three of these conditions:<ul class="list-disc list-inside mt-2 space-y-1"><li>Account level of 250 or higher</li><li>A win rate of 50% or greater for that season</li><li>A minimum number of games played — specifically 5 games per week (for Player leaderboards) or 2 games per week (for Hero, Role and Map leaderboards) multiplied by the number of weeks since the season started. So in week 4, a Player leaderboard requires 20 games played that season.</li></ul>On Hero, Role and Map leaderboards, the win rate and games played count only games on that hero, on heroes of that role, or on that map. The Match Prediction board (20 predictions) and the SL Rank board (in-game ranks) have their own rules.If fewer than 50 players meet the requirements, the games-played requirement is lowered in steps and the extra players are shown in separate groups. See "Why is the leaderboard split into groups?" below.',
                ],
                [
                    'q' => 'Why is the leaderboard split into groups?',
                    'a' => 'Early in a season, or on less-played heroes and party sizes, fewer than 50 players may meet the full games-played requirement. When that happens, the requirement is lowered by one game per week at a time, down to a minimum of 5 games, until at least 50 players qualify. Each step down becomes its own group, and each group shows the number of games it required.<ul class="list-disc list-inside mt-2 space-y-1"><li><strong>Group A</strong> met the full requirement.</li><li><strong>Group B</strong> met the requirement after one step down, <strong>Group C</strong> after two, and so on.</li></ul>Everyone in a higher group ranks above everyone in a lower group, even if their Heroes Profile Rating is lower. Without groups, a player with only a handful of games and a lucky win rate could jump ahead of players who put in the full number of games. Within each group, players are ranked by Heroes Profile Rating as usual, and rank numbers continue from one group to the next.',
                ],
                [
                    'q' => 'What is the Heroes Profile Rating and how is it calculated?',
                    'a' => 'The HP Rating is a custom score used to rank players on the leaderboard. It is intentionally not a pure MMR ranking — a pure MMR leaderboard would quickly be dominated by smurfs and players who reach a high MMR and stop playing, making it stale and uninteresting.<br><br>Instead, HP Rating combines three factors: your <strong>MMR</strong>, your <strong>win rate</strong>, and your <strong>games played</strong> for the season. On Hero, Role and Map leaderboards, all three are for that hero, role or map: the MMR is your Hero, Role or Map MMR, and the win rate and games played count only games on that hero, on heroes of that role, or on that map. Your MMR and win rate are your own; games played is measured against the most active players on that leaderboard and capped, so that spamming games alone cannot carry you to the top. The result rewards players who are actively playing, winning, and performing at a high level. You can see the exact formula by clicking "Leaderboard Requirements" on the <a href="/Global/Leaderboard" class="link-text">Leaderboard page</a>.',
                ],
                [
                    'q' => 'Why does Heroes Profile use HP Rating instead of just showing MMR?',
                    'a' => 'A pure MMR leaderboard has a fundamental flaw: once a player reaches a high MMR, it barely changes. That means the same accounts would sit at the top of every leaderboard indefinitely — especially smurfs, who can artificially inflate MMR and then stop playing. HP Rating solves this by factoring in active play each season. If you stop playing, your ranking falls even if your MMR stays high. There are tangible things you can do to climb: win more games, play consistently throughout the season.',
                ],
                [
                    'q' => 'What do the Rank Tier and MMR columns on the leaderboard show?',
                    'a' => 'The MMR depends on the board you are looking at:<ul class="list-disc list-inside mt-2 space-y-1"><li><strong>Player</strong>: each player\'s overall rating in this game type, from all their games.</li><li><strong>Hero</strong>: each player\'s rating on this one hero, compared with everyone else who plays it.</li><li><strong>Role</strong>: each player\'s rating in this role, from their games on any hero of that role.</li><li><strong>Map</strong>: each player\'s rating on this one map, from their games on it with any hero.</li></ul>The Rank Tier is the league that MMR falls into within that board\'s MMRs, so a Hero board\'s tier is measured against everyone\'s Hero MMR. The board is still ranked by HP Rating, not by MMR.',
                ],
                [
                    'q' => 'Why can I filter leaderboards by party size?',
                    'a' => 'A 5-stack premade team has a significant coordination advantage over solo players. Putting them on the same leaderboard makes it hard for solo players to compete at the top. Filtering by party size (Solo, Duo, Trio, Quad, 5-Stack, or All) lets you see how you rank against players who queued under the same conditions as you. Seasons before season 20 aren\'t split by party size.',
                ],
                [
                    'q' => 'When do seasons start and end?',
                    'a' => 'Leaderboards are split by season, using the start and end date of each one. See <a href="/FAQ#season-dates" class="link-text">Season Dates</a> on the FAQ page for every season so far.',
                ],
                [
                    'q' => 'Why are some of my games counted in the wrong season?',
                    'a' => 'Replay files don\'t say which season a game was played in, and Blizzard doesn\'t publish exact season start times. Heroes Profile sets the start of a new season when we notice it has changed, so the start time we use can be a few hours after the real one. Games you played in that gap are counted in the previous season, which is why your season stats can be a game or two off from what you see in game.<br><br>A game\'s season is saved when the replay is processed, and leaderboards and other pages are built from that. Moving a season\'s start time afterwards would leave those games out of sync with the new date, so we don\'t change season dates once a season has started.',
                ],
                [
                    'q' => 'When are leaderboards updated?',
                    'a' => 'Leaderboards are recalculated once a day, starting at 4am Eastern time. The calculation takes roughly 16 to 20 hours across all leaderboard types, so it usually finishes in the evening or overnight, Eastern time. If you played games today, they may appear on some leaderboards the same day, but check back the next day to make sure every leaderboard has been updated.',
                ],
            ],
        ],
        [
            'name' => 'Supporting Heroes Profile',
            'items' => [
                [
                    'q' => 'How can I support Heroes Profile?',
                    'a' => 'The best ways to support us are: <ul class="list-disc list-inside mt-2 space-y-1"><li>Subscribe on <a href="https://www.patreon.com/heroesprofile" target="_blank" class="link-text">Patreon</a> (any amount gets you ad-free, site flair, <a href="/Analytics" class="link-text">Player Analytics</a> and 5 more help assistant questions a day)</li><li>Donate through Open Collective, under <strong>Donate</strong> in the top menu</li><li>Tell other players about the site — word of mouth is our biggest growth driver</li><li>Upload your replays consistently to help grow the dataset</li><li>Submit bug reports and feedback on <a href="https://github.com/Heroes-Profile/heroesprofile/issues" target="_blank" class="link-text">GitHub</a></li></ul>',
                ],
                [
                    'q' => 'How do I link my Patreon membership to get ad-free?',
                    'a' => 'Log in with Battle.net, open <a href="/Profile/Settings" class="link-text">Settings</a>, and under <strong>Connections</strong> press <strong>Login with Patreon</strong>, signing in with the Patreon account that holds your membership. Once linked, Patreon shows as Connected with your Patreon email.<br><br>After subscribing and linking, it can take up to 15 minutes for ad-free and your other supporter features to take effect, and you may need to refresh the page. If you still see ads after that, or your membership won\'t link, <a href="/Contact" class="link-text">contact us</a> with your BattleTag.',
                ],
                [
                    'q' => 'Is Heroes Profile open source?',
                    'a' => 'Yes! The site code is publicly available on GitHub at <a href="https://github.com/Heroes-Profile/heroesprofile" target="_blank" class="link-text">Heroes-Profile/heroesprofile</a>. The uploader is also open source at <a href="https://github.com/Heroes-Profile/HeroesProfile.Uploader" target="_blank" class="link-text">HeroesProfile.Uploader</a>. Contributions and feedback are welcome.',
                ],
                [
                    'q' => 'How do I report a bug or request a feature?',
                    'a' => 'Submit bug reports at <a href="https://github.com/Heroes-Profile/heroesprofile/issues" target="_blank" class="link-text">GitHub Issues</a>. For feature requests and ideas, open a discussion at <a href="https://github.com/Heroes-Profile/heroesprofile/discussions" target="_blank" class="link-text">GitHub Discussions</a>. You can also use the <a href="/Contact" class="link-text">contact form</a> or email <a href="mailto:Zemill@heroesprofile.com" class="link-text">Zemill@heroesprofile.com</a>.',
                ],
                [
                    'q' => 'Does Heroes Profile have an API?',
                    'a' => 'Yes. The <a href="/Api" class="link-text">Heroes Profile API</a> needs an API account and a paid plan (Basic, Intermediate or Developer; a $5 or $10 Patreon pledge can also grant a plan). Each endpoint has a weekly allowance plus a per-minute limit, listed on <a href="/Api/EndpointLimits" class="link-text">Endpoint Limits</a>, and the documentation is at <a href="/Api/Docs" class="link-text">API Docs</a>. Getting started on that page has the whole documentation as one Markdown file to give to an AI assistant, and an OpenAPI file for developer tools. Global statistics through the API cover the last two major patches; the website has every patch. It is intended for reasonable use, not for bulk downloading the entire replay database. Any paid API plan also includes <a href="/Analytics" class="link-text">Player Analytics</a> for one Battle.net account you link on your API account page.',
                ],
            ],
        ],
    ],
    // Every main page, for the FAQ's Site Pages table and the help chat. {placeholders} aren't linked.
    // hero_url: the same page opened on one hero; {hero} is the hero's name.
    'pages' => [
        [
            'name' => 'Player Profiles',
            'note' => 'Search a BattleTag in the bar at the top of the site to open a profile. These examples use Zemill.',
            'viewer_note' => 'These links open your own profile. Search a BattleTag in the bar at the top of the site to open someone else\'s.',
            'items' => [
                ['name' => 'Profile', 'url' => '/Player/Zemill/67280/1', 'description' => 'Overview of a player: win rate, top heroes and maps, MMR, their real Storm League rank when it has been read, win rates by role, party size, week day and time of day, recent matches, and a profile card image to download or copy.'],
                ['name' => 'Heroes', 'url' => '/Player/Zemill/67280/1/Hero', 'description' => 'Stats for every hero the player has played.', 'hero_url' => '/Player/Zemill/67280/1/Hero/{hero}'],
                ['name' => 'Single Hero', 'url' => '/Player/Zemill/67280/1/Hero/Abathur', 'description' => 'One hero in depth: win rate, talent builds, maps, MMR and recent matches.'],
                ['name' => 'Maps', 'url' => '/Player/Zemill/67280/1/Map', 'description' => 'Stats on every map.'],
                ['name' => 'Single Map', 'url' => '/Player/Zemill/67280/1/Map/Cursed Hollow', 'description' => 'One map in depth: win rate, best heroes, Map MMR, awards, party size, win rate per season and recent matches.'],
                ['name' => 'Roles', 'url' => '/Player/Zemill/67280/1/Role', 'description' => 'Stats for each role.'],
                ['name' => 'Single Role', 'url' => '/Player/Zemill/67280/1/Role/Bruiser', 'description' => 'One role in depth.'],
                ['name' => 'Talents', 'url' => '/Player/Zemill/67280/1/Talents', 'description' => 'The player\'s most played build on every hero; pick a hero to see their talent choices and win rates.', 'hero_url' => '/Player/Zemill/67280/1/Talents/{hero}'],
                ['name' => 'Hero Talents', 'url' => '/Player/Zemill/67280/1/Talents/Abathur', 'description' => 'The player\'s talents and builds for one hero.'],
                ['name' => 'Matchups', 'url' => '/Player/Zemill/67280/1/Matchups', 'description' => 'How the player does with and against each hero.'],
                ['name' => 'Friends & Foes', 'url' => '/Player/Zemill/67280/1/FriendFoe', 'description' => 'Players they most often play with and against, and how those games go.'],
                ['name' => 'Party', 'url' => '/Player/Zemill/67280/1/Party', 'description' => 'Win rates by team party size, a summary, and Party Matchups: the player\'s party makeup against the enemy\'s. Filters: hero, map, game type, season and dates. The players they party with are on Friends & Foes.', 'hero_url' => '/Player/Zemill/67280/1/Party?hero={hero}'],
                ['name' => 'MMR', 'url' => '/Player/Zemill/67280/1/MMR', 'description' => 'Heroes Profile MMR over time for the player, a hero, a role or a map (Map MMR, e.g. ?game_type=qm&map=Cursed+Hollow), with the current MMR and league tier, and a table of each game\'s MMR change.', 'hero_url' => '/Player/Zemill/67280/1/MMR?hero={hero}'],
                ['name' => 'Awards', 'url' => '/Player/Zemill/67280/1/Awards', 'description' => 'End-of-match awards earned, and the games they came from.'],
                ['name' => 'Latest Match', 'url' => '/Player/Zemill/67280/1/Match/Latest', 'description' => 'Opens the player\'s most recent uploaded game on its Single Match page.'],
                ['name' => 'Match History', 'url' => '/Player/Zemill/67280/1/Match/History', 'description' => 'Every uploaded game, with filters.', 'hero_url' => '/Player/Zemill/67280/1/Match/History?hero={hero}'],
            ],
        ],
        [
            'name' => 'Global Stats',
            'note' => 'Stats across every uploaded replay.',
            'items' => [
                ['name' => 'Hero Stats', 'url' => '/Global/Hero', 'description' => 'Win rate, pick rate, ban rate and more for every hero: the current meta. A Table / Chart toggle switches to a bubble chart, and there are Tier List and Patch Notes panels. The Stat Filter in the advanced filters (the sliders button next to Filter) adds each hero\'s average per game for a stat, like siege, hero or spell damage.', 'hero_url' => '/Global/Hero?hero={hero}'],
                ['name' => 'Hero Overview', 'url' => '/Global/Hero/Abathur', 'description' => 'One hero over every patch since 2014: all-time and latest-patch win rate, a per-patch chart of win rate, pick rate, ban rate and popularity (by major, sub or minor patch, with the Beta, Launch and 2.0 marked), all-time averages per game for 38 stats, best and worst patches, pick and ban rate by draft slot, win rate by party size, the most played builds since launch with Win Chance, and the best and worst maps, teammates and opponents. Filters: game type, region and, optionally, a range of patches (Timeframes). Hovering Hero Stats in the menu lists every hero; each opens their Hero Overview.', 'hero_url' => '/Global/Hero/{hero}'],
                ['name' => 'Hero Map Stats', 'url' => '/Global/Hero/Maps', 'description' => 'How each hero does on each map.', 'hero_url' => '/Global/Hero/Maps/{hero}'],
                ['name' => 'Talents', 'url' => '/Global/Talents', 'description' => 'Every hero\'s most played build; pick a hero to see talent win rates and popular builds.', 'hero_url' => '/Global/Talents/{hero}'],
                ['name' => 'Hero Talents', 'url' => '/Global/Talents/Abathur', 'description' => 'One hero\'s talents and builds.'],
                ['name' => 'Talent Builder', 'url' => '/Global/Talents/Builder', 'description' => 'Build a talent path and see how it performs. Its Alluvial Diagram shows every build path through the talent tiers: line width is games played, colour is win rate.', 'hero_url' => '/Global/Talents/Builder/{hero}'],
                ['name' => 'Matchups', 'url' => '/Global/Matchups', 'description' => 'How each hero does with and against every other hero.', 'hero_url' => '/Global/Matchups/{hero}'],
                ['name' => 'Matchup Talents', 'url' => '/Global/Matchups/Talents', 'description' => 'Talent win rates for a hero when playing with or against another hero. Two heroes open straight from the URL: /Global/Matchups/Talents/{hero}/{other hero}.'],
                ['name' => 'Draft Stats', 'url' => '/Global/Draft', 'description' => 'Pick and ban rates by draft order.', 'hero_url' => '/Global/Draft/{hero}'],
                ['name' => 'Compositions', 'url' => '/Global/Compositions', 'description' => 'Win rates for team compositions by role.'],
                ['name' => 'Party Stats', 'url' => '/Global/Party', 'description' => 'Win rates by party size, and Party Matchups: each party makeup against each enemy makeup.'],
                ['name' => 'Leaderboards', 'url' => '/Global/Leaderboard', 'description' => 'Top players by Heroes Profile Rating on Player, Hero, Role and Map boards, plus Match Prediction and real Storm League rank boards.'],
            ],
        ],
        [
            'name' => 'Matches & Tools',
            'items' => [
                ['name' => 'Home', 'url' => '/', 'description' => 'The number of replays uploaded, the latest game, and tiles for profiles, Analytics, global stats, the Drafter, leaderboards and the API.'],
                ['name' => 'Heroes', 'url' => '/Heroes', 'description' => 'Every hero\'s abilities, talents and base stats from the game files, with tooltips scaled to any level from 1 to 30, plus an About tab with lore, hero art and summoned unit stats.', 'hero_url' => '/Heroes/{hero}'],
                ['name' => 'Drafter', 'url' => '/Drafter', 'description' => 'Draft helper that suggests picks and bans from Heroes Profile data.'],
                ['name' => 'Replay Search', 'url' => '/Match/Search', 'description' => 'Find recent uploaded games by game type, map, heroes, players and more.'],
                ['name' => 'Single Match', 'url' => '/Match/Single/{replay ID}', 'description' => 'One game in full: teams, talents, stats and the draft. Open one from any match list. Each player\'s stats are grouped as Combat (kills, deaths, hero damage, escapes), Siege (siege, structure, minion and lane merc. damage), Macro (experience contribution, merc. camp captures, watch tower captures, team exp.), Team Fight, Defense/Healing (healing, protection, crowd control) and Other. It also has Match Scores, the draft order, each player\'s HP MMR change (Map MMR included) and team experience, plus Watch Replay and Download Replay buttons for logged-in users.'],
                ['name' => 'Match Prediction Game', 'url' => '/Match/Prediction/Game', 'description' => 'Look at a draft and guess which team won.'],
                ['name' => 'PreMatch', 'url' => '/PreMatch/Results/{prematch ID}', 'description' => 'Pre-match look at both teams, opened by the Heroes Profile Uploader when a game loads.'],
                ['name' => 'Player Analytics', 'url' => '/Analytics', 'description' => 'Deep analysis of your season replays (alpha): free trial, then Patreon or a paid API plan.'],
                ['name' => 'Analytics Tabs', 'url' => '/Analytics/Deaths', 'description' => 'Each Analytics tab has its own page: /Analytics/Deaths, /Analytics/Map (Map & Positions), /Analytics/Positioning, /Analytics/Objectives (Objectives & Bosses), /Analytics/Timelines, /Analytics/Activity, /Analytics/Sessions, /Analytics/Coaching, /Analytics/Stacks (Party) and /Analytics/Match/History.'],
                ['name' => 'Analytics: One Match', 'url' => '/Analytics/Match/Single/{replay ID}', 'description' => 'Every Analytics tab for one of your games, compared with your usual on that hero. Open it with Analyze in Analytics Match History.'],
                ['name' => 'Replay Viewer', 'url' => '/Analytics/Match/Single/{replay ID}/Replay', 'description' => 'Watch a season game on the minimap (alpha), with a top bar, each team\'s win chance, commentary, an event feed and How each player played. Needs a Battle.net login; open it with Watch Replay on a match page or in Replay Search.'],
                ['name' => 'Analytics Sample', 'url' => '/Analytics/Sample', 'description' => 'A sample of Player Analytics anyone can view.'],
                ['name' => 'Replay Viewer Sample', 'url' => '/Analytics/Sample/Match/Single', 'description' => 'A sample game in the replay viewer anyone can open.'],
                ['name' => 'Community Poll', 'url' => '/Poll/{poll name}', 'description' => 'A community poll, linked when one is running. Voting needs a Battle.net login; you can add a private comment, and results show after you vote or once it closes.'],
                ['name' => 'Randomize Me', 'url' => '/Tools/RandomizeMe', 'description' => 'A random hero with a real talent build to try, plus a random map, region and game type; reroll any of them.'],
                ['name' => 'Activity Graphs', 'url' => '/Tools/Activity', 'description' => 'Unique players per month from uploaded replays, back to 2014.'],
                ['name' => 'Auto Battler', 'url' => '/Tools/AutoBattler', 'description' => 'Build two AI teams with full talent builds and watch them play in the Veteran Introduction.'],
                ['name' => 'Xal\'atath Event Recap', 'url' => '/Event/Xalatath', 'description' => 'The Void Gazette: final totals from the Xal\'atath takeover, how many players found her eye and earned the Mark of the Void, top players, and your own contribution.'],
            ],
        ],
        [
            'name' => 'Esports',
            'items' => [
                ['name' => 'Community Esports', 'url' => '/Esports', 'description' => 'All community esports leagues, tournaments and series on Heroes Profile.'],
                ['name' => 'NGS', 'url' => '/Esports/NGS', 'description' => 'NGS standings, divisions, teams, players and matches.'],
                ['name' => 'CCL', 'url' => '/Esports/CCL', 'description' => 'Community Clash League: organizations, matches and stats.'],
                ['name' => 'Masters Clash', 'url' => '/Esports/MastersClash', 'description' => 'Masters Clash teams, matches and stats.'],
                ['name' => 'Heroes International', 'url' => '/Esports/HeroesInternational', 'description' => 'Pick the main Heroes International event or the Nations Cup, each with its teams, matches and stats.'],
                ['name' => 'Nut Cup', 'url' => '/Esports/NutCup', 'description' => 'Nut Cup hero and talent stats.'],
                ['name' => 'HGC and More: tournaments and series', 'url' => '/Esports/Other', 'description' => 'HGC and other past tournaments and series. Each series (/Esports/Other/{series}) has its teams, recent matches, players and hero and talent stats.'],
                ['name' => 'NGS Division', 'url' => '/Esports/NGS/Division/{division}', 'description' => 'One NGS division and its match history.'],
                ['name' => 'Esports Team', 'url' => '/Esports/{league}/Team/{team}', 'description' => 'One team in a league, with its match history. CCL uses /Esports/CCL/Organization/{team}.'],
                ['name' => 'Esports Player', 'url' => '/Esports/{league}/Player/{battletag}/{player ID}', 'description' => 'A profile-style page built from one league\'s games: heroes, maps, roles, talents, matchups, Friends & Foes and match history.'],
                ['name' => 'Esports Match', 'url' => '/Esports/{league}/Match/Single/{replay ID}', 'description' => 'One esports game, with the other games of the series and the map bans.'],
            ],
        ],
        [
            'name' => 'Site & Account',
            'items' => [
                ['name' => 'Upload', 'url' => '/Upload', 'description' => 'Upload replays and download the Heroes Profile Uploader.'],
                ['name' => 'Uploader', 'url' => '/Upload/Uploader', 'description' => 'Guide to the Heroes Profile Uploader.'],
                ['name' => 'Embed the Uploader', 'url' => '/Upload/Widget', 'description' => 'For site owners: embed the replay uploader on your own site.'],
                ['name' => 'FAQ', 'url' => '/FAQ', 'description' => 'Answers to common questions, every site page, season dates, patch history and match awards.'],
                ['name' => 'Contact', 'url' => '/Contact', 'description' => 'Contact the Heroes Profile team.'],
                ['name' => 'Profile Settings', 'url' => '/Profile/Settings', 'description' => 'Your account settings. Needs a Battle.net login.'],
                ['name' => 'Classic Design', 'url' => '/Design/classic', 'description' => 'Switch to the old design of the site, at old.heroesprofile.com (the Classic design link in the footer). /Design/new switches back.'],
                ['name' => 'Team', 'url' => '/Team', 'description' => 'The people behind Heroes Profile.'],
                ['name' => 'The 2026 Redesign', 'url' => '/Redesign/2026', 'description' => 'What changed in the 2026 redesign of the site.'],
                ['name' => 'Privacy Policy', 'url' => '/Privacy/Policy', 'description' => 'The site\'s privacy policy.'],
                ['name' => 'Terms of Service', 'url' => '/Terms/Of/Service', 'description' => 'The site\'s terms of service.'],
                ['name' => 'API', 'url' => '/Api', 'description' => 'The Heroes Profile API: plans, sign-up and your API account.'],
                ['name' => 'API Docs', 'url' => '/Api/Docs', 'description' => 'Documentation for every API endpoint.'],
                ['name' => 'API Endpoint Limits', 'url' => '/Api/EndpointLimits', 'description' => 'Each API endpoint\'s weekly allowance and per-minute limit per plan.'],
                ['name' => 'API Developer Tier', 'url' => '/Api/DeveloperTier', 'description' => 'Request the Developer API plan.'],
                ['name' => 'API Migration', 'url' => '/Api/Migrating', 'description' => 'Moving from the old Heroes Profile API to v1.'],
                ['name' => 'API Account', 'url' => '/Api/Account', 'description' => 'Your API keys and usage, Twitch setup, and the Battle.net link for Player Analytics. Billing is at /Api/Account/Billing. Needs an API login.'],
                ['name' => 'Change Log', 'url' => '/Github/Change/Log', 'description' => 'Recent changes to the site.'],
                ['name' => 'Twitch', 'url' => '/Twitch', 'description' => 'Streamers using the Heroes Profile Twitch extension (beta), live channels first, with how to open the extension while watching.'],
                ['name' => 'Streamer Code of Conduct', 'url' => '/Twitch/Guidelines', 'description' => 'The rules for channels listed on the Heroes Profile streamer page.'],
            ],
        ],
    ],
];
