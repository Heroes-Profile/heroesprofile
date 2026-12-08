<template>
  <!-- The methodology for the open tab: abstract always shown, the rest on request -->
  <article class="bg-surface rounded-panel p-4 md:p-6 flex flex-col gap-4">
    <header>
      <p class="text-xs uppercase text-lteal font-semibold mb-1">{{ $t('Methodology') }}</p>
      <h2 class="text-2xl font-bold mb-1">{{ paper.title }}</h2>
      <p class="text-sm text-subtext">{{ $t('Heroes Profile Analytics') }} &middot; {{ paper.version }}</p>
    </header>

    <section class="max-w-[60rem]">
      <h3 class="text-lg font-bold mb-1">{{ $t('Abstract') }}</h3>
      <p class="text-sm leading-relaxed text-subtext">{{ paper.abstract }}</p>
    </section>

    <div v-if="open" class="max-w-[60rem] flex flex-col gap-6">
      <section v-for="(section, index) in sections" :key="index">
        <h3 class="text-lg font-bold mb-2">{{ index + 1 }}. {{ section.heading }}</h3>
        <template v-for="(block, b) in section.body" :key="b">
          <p v-if="typeof block === 'string'" class="text-sm leading-relaxed text-subtext mb-2">{{ block }}</p>
          <p v-else-if="block.formula" class="text-sm bg-surface-1 rounded-control px-3 py-2 mb-2 overflow-x-auto">{{ block.formula }}</p>
          <p v-else-if="block.parts" class="text-sm leading-relaxed text-subtext mb-2">
            <template v-for="(part, i) in block.parts" :key="i">
              <a v-if="part.href" :href="part.href" target="_blank" class="link-text">{{ part.label }}</a>
              <template v-else>{{ part }}</template>
            </template>
          </p>
          <ul v-else-if="block.list" class="list-disc ml-6 text-sm leading-relaxed text-subtext mb-2">
            <li v-for="(item, i) in block.list" :key="i">{{ item }}</li>
          </ul>
        </template>
      </section>
    </div>

    <!-- After the sections, so Hide is where the reading ends -->
    <custom-button
      class="self-start"
      @click="open = !open"
      :text="open ? $t('Hide the methodology') : $t('Read the full methodology')"
      :alt="open ? $t('Hide the methodology') : $t('Read the full methodology')"
      size="small"
      :ignoreclick="true"
    ></custom-button>
  </article>
</template>

<script>
export default {
  name: 'AnalyticsPaper',
  props: {
    tab: String,
  },
  data() {
    return {
      open: false,
      // How every game reaches Analytics; the start of each methodology's Data section
      sharedData: [
        this.$t('Data come from Heroes of the Storm replay files uploaded to Heroes Profile. Only games played on or after 2 October 2026, 16:00 UTC (the start of the 2026 season 3) are eligible. Raw replay files from that point on are kept in long-term storage, so any game can be analyzed again later as methods improve.'),
        this.$t('When a game is analyzed, its replay is parsed in full by a modified version of the open-source Heroes.ReplayParser library (version 1.2.20, with the game\'s unit events enabled) into an "extract" (version 3). The extract records every hero death with its time, position, victim and killers; structure and camp captures; team levels; periodic experience breakdowns; talent picks; every ability command and move order with its target; and hero positions. Positions are either real (from the game\'s own position events, deaths and regeneration-globe pickups) or estimated (the target point of a move or ability order). Most positions are estimates, which we flag throughout.'),
        this.$t('Each extract is loaded into an analytical database alongside the site\'s own records of the game (game type, map, players, heroes, teams, results and party sizes). A game counts towards your numbers once it has been processed; the progress bar at the top of the page shows how many of your season games that is.'),
        this.$t('Comparisons labelled "global" use a fixed random sample of all eligible games: those whose replay ID ends in a value below the sample threshold (replay ID mod 1000 < 100, currently a 10% sample). These games are processed nightly regardless of who uses Analytics, so the comparison group is not tilted towards players who use the tool. Unless stated otherwise, global numbers are computed under the same game type, map and hero filters as yours.'),
        this.$t('One match: when a single match is picked (from the Match list, Match History or the replay viewer), every number labelled "this match" comes from that match alone. Global is then the sample filtered to that game\'s hero, map and game type, and "your usual" is all your other processed games on the same hero, on any map and in any mode. One game is a small sample by nature: read its numbers as what happened in that game, not as a habit. Sessions and Party need many games and are not shown for one game.'),
      ],
      // Per tab: { title, version, abstract, sections: [{ heading, shared?, body: [string | { formula } | { list } | { parts: [string | { label, href }] }] }] }.
      // Update a tab's entry whenever its queries or rules change.
      papers: {
        deaths: {
          title: this.$t('Where, when and how you die: a spatial and contextual analysis of hero deaths'),
          version: this.$t('Extract v3 · Coaching rules v1 · October 2026'),
          abstract: this.$t('We characterise each player\'s deaths by location, game phase and context (how many enemies were involved, the team level difference at the time, and which half of the map the death occurred on) and compare these distributions with a global sample of games under identical filters. We also identify the enemy heroes and players most often involved in a player\'s deaths, and the opponents a player most often kills.'),
          sections: [
            { heading: this.$t('Introduction'), body: [
              this.$t('Deaths are the most direct cost a player imposes on their team: each one removes a hero from the map, concedes experience and frequently enables an enemy objective. Raw death counts say little about why deaths happen, however. This tab decomposes deaths along the dimensions that coaching most often addresses: where on the map, at what point in the game, in what kind of engagement, and against whom.'),
            ] },
            { heading: this.$t('Data'), shared: true, body: [
              this.$t('This tab uses every hero death in your processed games and in the global sample: its game time in seconds, its map position, the victim, and the full list of heroes credited with the kill (all players who contributed, not only the final blow).'),
            ] },
            { heading: this.$t('Methods'), body: [
              this.$t('Death map. Each death is plotted at its recorded position on the in-game minimap. Death positions are real positions taken from the game\'s death events, not estimates.'),
              this.$t('Game phase. Deaths are assigned to five phases by game time: 0-5, 5-10, 10-15, 15-20 and 20+ minutes. For each phase we report the mean number of deaths per game, counting games with no deaths in that phase as zero. We also report the mean time of a player\'s first death (over games with at least one death only) and the share of games with no deaths ("deathless games").'),
              this.$t('Engagement type. A death is classified by the number of enemy heroes credited with the kill:'),
              { list: [
                this.$t('no hero killer: killed by minions, structures, mercenaries or bosses;'),
                this.$t('ganked: one or two enemy heroes involved;'),
                this.$t('teamfight: three or more enemy heroes involved.'),
              ] },
              this.$t('Level context. For each death we look up both teams\' levels at that moment and classify the death as occurring while behind, even or ahead in levels.'),
              this.$t('Map half. Each team\'s base is estimated as the average position of its heroes\' first recorded positions in the game (their spawn). A death is "on the enemy half" when it is closer to the enemy base than to the player\'s own. Overextension is the share of deaths on the enemy half, broken down by game phase.'),
              this.$t('Nemesis and victims. We count, across all games under the filters, how often each enemy hero (and each enemy player) appears among the killers of your deaths, and how often each enemy hero (and player) dies with you among their killers.'),
            ] },
            { heading: this.$t('Definitions'), body: [
              { list: [
                this.$t('Death map: one dot per death of yours with a recorded position, on the selected map. Colour is the engagement type; hovering shows the game time and whether the death was on the enemy half. With no single map in the filter, the player picks one from tiles showing each map\'s death count.'),
                this.$t('Ganked: share of your deaths where one or two enemy players were credited with the kill.'),
                this.$t('Teamfight: share of your deaths where three or more enemy players were credited with the kill.'),
                this.$t('No hero killer: deaths with no enemy player credited (minions, structures, mercenaries, bosses). Shown on the map only; these deaths still count in the denominator of every share.'),
                this.$t('Level Behind / Even / Ahead: share of your deaths where your team\'s level was lower than, equal to, or higher than the enemy team\'s at the moment of death.'),
                this.$t('Enemy Half: share of your deaths that were closer to the enemy base than to your own.'),
                this.$t('First Death: mean game time of your first death, over games in which you died.'),
                this.$t('Deathless Games: share of your games with zero deaths.'),
                this.$t('Deaths per game by game phase: mean number of your deaths per game in each 5-minute window.'),
                this.$t('Share of deaths on the enemy half, by game phase: within each window, enemy-half deaths divided by all deaths.'),
                this.$t('Heroes / players that kill you most: for each enemy hero or player, the number of your deaths they were credited in (assists included). Top 15 heroes, top 10 players.'),
                this.$t('Heroes / players you kill most: for each enemy hero or player, the number of their deaths you were credited in (assists included). Top 15 heroes, top 10 players.'),
                this.$t('Global: the same statistic over every player-game in the global sample under your filters. The nemesis and victim lists have no global comparison.'),
              ] },
              { formula: this.$t('ganked share = deaths with 1-2 credited killers / all deaths') },
              { formula: this.$t('deaths per game in phase p = Σ deaths in p / games (including deathless games)') },
            ] },
            { heading: this.$t('Statistical analysis'), body: [
              this.$t('All rates are means over player-games. Shares are computed as a ratio of totals (for example, deaths on the enemy half divided by all deaths), not as an average of per-game ratios, so games with more deaths carry proportionally more weight. Your values are shown next to the same statistic for every player-game in the global sample under the same filters.'),
              { formula: this.$t('enemy-half share = Σ deaths on enemy half / Σ deaths') },
              this.$t('No significance testing is applied: the tab is descriptive. With few games, differences between you and the global sample can be large by chance alone; as a rough guide, treat differences in shares as meaningful only once a category contains at least 20 of your deaths.'),
            ] },
            { heading: this.$t('Limitations'), body: [
              this.$t('Kill credit includes assists, so a hero appearing among your killers did not necessarily deal the final blow. The map-half split uses straight-line distance to each base, which is a coarse proxy for map control on maps with unusual layouts. Players who hide their profile are counted but not named in the nemesis lists.'),
              this.$t('A team\'s base position comes from its heroes\' first recorded positions, which can occasionally be an order target rather than a real position. When it is missing, the death is counted as not on the enemy half. Deaths in the first seconds before any team level is recorded are counted as neither behind, even nor ahead.'),
            ] },
          ],
        },

        map: {
          title: this.$t('Positional tendencies: a heatmap analysis of hero positioning and command targets'),
          version: this.$t('Extract v3 · Coaching rules v1 · October 2026'),
          abstract: this.$t('We estimate where a player spends time on each map using the real hero positions recorded in replays, and separately map where the player directs move and ability orders. We summarise vertical lane preference by splitting each map into thirds.'),
          sections: [
            { heading: this.$t('Introduction'), body: [
              this.$t('Where a player stands, and where they click, reflect lane assignment, rotations and risk-taking. This tab visualises both, per map.'),
            ] },
            { heading: this.$t('Data'), shared: true, body: [
              this.$t('Two kinds of points are used: real hero positions (from the game\'s position events, death locations and regeneration-globe pickups) and estimated positions (the target points of move and ability orders, at most one per second of each kind). Points from early replays that did not record whether a point was real or estimated are excluded from both maps.'),
            ] },
            { heading: this.$t('Definitions'), body: [
              { list: [
                this.$t('Real position: a point where the hero actually stood, taken from the game\'s periodic position updates, death locations or regeneration-globe pickups. Each second keeps only its first real point.'),
                this.$t('Estimated position: the target point of a move or ability order. It shows where the player clicked, not where the hero was.'),
                this.$t('Cell: a 4 × 4 map-unit square; its value is the number of points that fall inside it across the player\'s filtered games.'),
                this.$t('Left base / Right base: the side the player started on, told apart by where the map\'s structures are. Bases differ by side and the map is not mirrored, so each side is shown separately. When the side can\'t be told, they show as Team 1 / Team 2.'),
                this.$t('Map list: with no single map in the filter, every map the player has data on, as tiles in alphabetical order; the player picks one to draw.'),
              ] },
            ] },
            { heading: this.$t('Methods'), body: [
              this.$t('Heatmap. Real positions are binned into 4 × 4 map-unit cells per map and team. Cell intensity is proportional to the number of points in the cell. Only real positions are used, because estimated positions are click targets rather than places the hero actually stood.'),
              this.$t('"Where you click". The same binning is applied to estimated positions only, showing where a player sends their hero and abilities.'),
              this.$t('Lane thirds. For the selected map, the vertical extent of the map\'s structures and camps (town, building and camp positions averaged from objective events) is divided into three equal bands (top, middle, bottom). Each band\'s share of all real-position points for the selected team is reported; points above the highest or below the lowest structure count toward the top or bottom band. This is a rough proxy for lane preference on three-lane maps.'),
            ] },
            { heading: this.$t('Statistical analysis'), body: [
              this.$t('The heatmap is a count density; no smoothing is applied beyond the 4-unit binning. Shares are ratios of point counts.'),
            ] },
            { heading: this.$t('Limitations'), body: [
              this.$t('Real positions are sparse (roughly one in ten recorded points), so the heatmap undersamples quiet periods such as walking between lanes. Thirds are a geometric approximation and do not follow each map\'s actual lane paths.'),
            ] },
          ],
        },

        timelines: {
          title: this.$t('Tempo and conversion: level leads, talent-tier timing, objective control and takedown participation'),
          version: this.$t('Extract v3 · Coaching rules v1 · October 2026'),
          abstract: this.$t('We describe how a player\'s games unfold over time: the team level difference minute by minute, win rates from behind, even and ahead at fixed checkpoints, which team reaches talent tiers 10 and 20 first, the timing and conversion of the first objective, camp and fort, end-of-game experience sources, and the player\'s participation in their team\'s takedowns. Each is compared with the global sample under the same filters.'),
          sections: [
            { heading: this.$t('Introduction'), body: [
              this.$t('Heroes of the Storm games are decided by tempo: shared team experience, talent-tier spikes at levels 10 and 20, and converting advantages into objectives and structures. This tab measures each of these from the replay\'s own timelines.'),
            ] },
            { heading: this.$t('Data'), shared: true, body: [
              this.$t('This tab uses team level-up times, periodic experience breakdowns (minion, creep, structure, hero and passive experience), objective and camp captures, structure destructions, and hero deaths with their killers.'),
            ] },
            { heading: this.$t('Methods'), body: [
              this.$t('Level lead. For each minute m of each game, each team\'s level is the highest level reached at or before 60·m seconds. The lead is your team\'s level minus the enemy\'s, averaged over all games still running at that minute, and also separately for won and lost games.'),
              this.$t('Comebacks. At 10, 15 and 20 minutes, each game is classified as behind, even or ahead in levels, and the win rate is computed for each state.'),
              this.$t('Talent tiers. For each game we record which team reached level 10 (and 20) first, strictly before the enemy, and the win rate when your team did.'),
              this.$t('Objective timing. The game times of your team\'s first map objective, first mercenary camp and first enemy fort destroyed are averaged, together with the win rate in games where your team got each one first.'),
              this.$t('Experience sources. The final experience breakdown of your team is averaged by source, separately for won and lost games.'),
              this.$t('Takedowns. For each enemy death we record whether you were credited as a killer. Participation is the share of enemy deaths you took part in, pooled over all games; takedowns and solo kills per game are per-game means. Takedowns are also split into five-minute phases (0-5, 5-10, 10-15, 15-20 and 20+ minutes).'),
            ] },
            { heading: this.$t('Definitions'), body: [
              { list: [
                this.$t('Level lead: your team\'s level minus the enemy team\'s level at a given minute. Positive means your team is ahead.'),
                this.$t('Behind / even / ahead: your team\'s level at the checkpoint is lower than, equal to, or higher than the enemy\'s. Games shorter than the checkpoint are excluded.'),
                this.$t('First to 10 / 20: your team reached level 10 (or 20) strictly before the enemy, or the enemy never reached it. Reaching it at the same second does not count.'),
                this.$t('First objective, camp, fort: the game time of your team\'s first map-objective event, first mercenary camp capture, and first destroyed enemy fort. Averages include only games where the event happened.'),
                this.$t('First objective / camp / fort win %: win rate in games where your team got that event before the enemy did, or the enemy never got it.'),
                this.$t('Experience sources: minions, mercenary camps, structures, heroes, and passive (the experience every team gains automatically over time), taken from the last experience report in each game.'),
                this.$t('Takedown: an enemy hero death where you are among the credited killers (kill or assist). A solo kill is one where you are the only credited player.'),
                this.$t('Global: a sample of all players\' games under the same game type, map and hero filters.'),
              ] },
            ] },
            { heading: this.$t('Statistical analysis'), body: [
              { formula: this.$t('participation = Σ enemy deaths with you among the killers / Σ enemy deaths') },
              this.$t('Means at each minute use only games still running at that minute, so late minutes rest on fewer, longer games and are noisier. Win rates conditional on a state (for example "behind at 15 minutes") are reported with their game counts so small groups can be discounted.'),
            ] },
            { heading: this.$t('Limitations'), body: [
              this.$t('Level is a team-wide quantity; differences reflect the whole team, not one player. "First objective" depends on the map\'s mechanic and is only comparable across games on the same map.'),
            ] },
          ],
        },

        activity: {
          title: this.$t('Mechanical activity: command rates, talent timing and ability usage reconstructed from replay commands'),
          version: this.$t('Extract v3 · Coaching rules v1 · October 2026'),
          abstract: this.$t('We measure a player\'s command rate over the course of a game, the timing of their talent picks, and per-ability usage. Ability identities are recovered by rebuilding the game\'s ability catalogue from its data files, and checked against how each hero actually uses its abilities in replays. Presses are distinguished from casts with a rule combining a repeat-press window and each ability\'s base cooldown.'),
          sections: [
            { heading: this.$t('Introduction'), body: [
              this.$t('Replays store every ability command a player issues, but only as numeric identifiers ("links") into the game\'s internal ability catalogue, which is not shipped with the replay. Turning these into named abilities makes it possible to study how and when players use their kit.'),
            ] },
            { heading: this.$t('Data'), shared: true, body: [
              this.$t('This tab uses every ability command (link, command index, game time and target), talent pick times, and a mapping table from ability link to ability name, slot and icon for each game build.'),
            ] },
            { heading: this.$t('Methods'), body: [
              this.$t('Command rate. Commands per minute counts every ability, attack and stop command in each game minute (plain move orders are excluded), averaged over games.'),
              this.$t('Talent timing. The mean game time at which each talent tier (levels 1, 4, 7, 10, 13, 16, 20) is picked.'),
              { parts: [this.$t('Ability mapping. The game numbers abilities in the order its data files first mention them. We rebuild that order for each game build from the game\'s data files, following the construction rules worked out by the '), { label: this.$t('hotsixors project by K-JBoon'), href: 'https://github.com/K-JBoon/hotsixors' }, this.$t(' (Apache License 2.0), which we ported into our own tooling: mods load in a fixed order, a slot is claimed at an ability\'s first mention in a link field, shared cooldown and charge pools are not links, and a few late-resolved fields reserve slots at the end of their file. For build 98348 our rebuild matches hotsixors\' published table exactly (1,316 links). We confirmed it against replays: every hero\'s basic abilities appear in nearly all of its games from the first minute, heroics only after level 10, and generic commands (stop, attack, mount, hearthstone) match a scripted test game.')] },
              this.$t('Presses and casts. Every key press is a press. A press counts as a cast unless it repeats the previous press of the same ability within 2 seconds, or the ability has a single charge and a known base cooldown and less than 60% of that cooldown has passed since the last counted cast (the margin allows for cooldown reduction). Where an ability sends two command indexes per press, the busiest index represents it.'),
              { formula: this.$t('cast if (t − last press > 2 s) and not (single charge ∧ known cooldown c ∧ t − last cast < 0.6·c)') },
              this.$t('Usage over the game. For a selected ability, presses and casts per game minute are averaged over games still running at that minute, alongside your deaths and takedowns per minute.'),
            ] },
            { heading: this.$t('Definitions'), body: [
              { list: [
                this.$t('Ability commands per minute: ability, attack and stop orders you issued in each game minute (move orders are excluded), averaged over the games still running at that minute. Each game\'s last, partial minute counts as a full minute, so the final points run slightly low.'),
                this.$t('Talent pick time: the mean game time at which you chose the talent for each tier. This is the moment of the click, which can be later than when the team reached the level.'),
                this.$t('Presses per game: every press or order of the ability, summed and divided by all your games on that hero, including games where it was never pressed.'),
                this.$t('Casts per game: presses grouped into estimated uses by the cast rule above, divided the same way. Games recorded before casts were stored are filled in at the rate of the games that have them.'),
                this.$t('Global presses, global casts, global games used in: the same figures for the same hero from the global sample of other players\' games under the same filters.'),
                this.$t('Games used in: the share of your games on that hero with at least one press of the ability.'),
                this.$t('First use: the mean game time of the first press, over the games where the ability was pressed.'),
                this.$t('Per game, in that minute (ability graph): for each game minute, the total presses or casts divided by your games on that hero still running at that minute; games with no press count as zero. Your lines stop once fewer than 5 of your games were still running. Deaths and takedowns per game use the same denominator and are drawn on the right axis.'),
              ] },
              this.$t('Why presses can far exceed casts: Attack is a clear example. Players give many attack orders per game, but casts merge presses within 2 seconds of the previous press, so casts roughly count separate bursts of attacking. The auto-attacks themselves are not stored in replays; only the orders are.'),
            ] },
            { heading: this.$t('Statistical analysis'), body: [
              this.$t('All usage figures are per-game means; "games used in" is the share of games with at least one press. Comparisons with the global sample are made per hero, so ability usage is always compared like for like.'),
            ] },
            { heading: this.$t('Limitations'), body: [
              this.$t('Command times are recorded to the second. Base cooldowns ignore talents and cooldown resets, so casts can be undercounted for abilities that reset early. A new game patch requires the mapping to be rebuilt from that build\'s data files; games on a build with no mapping yet use the newest earlier build\'s.'),
              this.$t('Late game minutes are averaged over only the few games that last that long, so per-minute figures there are noisy.'),
            ] },
          ],
        },

        sessions: {
          title: this.$t('Play sessions, timing and disconnects: behavioural patterns across consecutive games'),
          version: this.$t('Extract v3 · Coaching rules v1 · October 2026'),
          abstract: this.$t('We group a player\'s games into play sessions and examine win rate by position within a session and after wins and losses (a test for "tilt"), by time of day and day of week, by game length and by map, and in games affected by disconnects on either team.'),
          sections: [
            { heading: this.$t('Introduction'), body: [
              this.$t('Performance can depend on when and how long a player plays as much as on in-game decisions. This tab looks at those patterns across a player\'s game history.'),
            ] },
            { heading: this.$t('Data'), shared: true, body: [
              this.$t('This tab uses each game\'s end time, length, map and result, and the leave and rejoin events of every player.'),
            ] },
            { heading: this.$t('Definitions'), body: [
              { list: [
                this.$t('Session: a run of consecutive games in which no more than 30 minutes pass between the end of one game and the start of the next (a replay records when the game ended; the start is that minus the game length). Sessions are built from all your processed games; the filters then choose which games are counted, each at its real place in its session.'),
                this.$t('How you played by game number in a session: deaths, overstaying lost fights and caught first (each defined as on the Coaching tab) as totals per 10 minutes of game across the games at that place; fight presence and objective presence as the average of each game\'s share; time dead as the average share of each game spent dead (from the scoreboard). They come from the nightly coaching run, so a game joins these lines the day after it is processed; win rate counts it straight away.'),
                this.$t('Sessions and games per session: sessions containing at least one game that matches the filters, and their average length in games (all games, matching or not).'),
                this.$t('Win rate after a win (or loss): win rate in games whose previous game in the same session was a win (or loss). The first game of a session has no previous game and is excluded.'),
                this.$t('Disconnect: a leave event by any player more than 30 seconds before the game ended, whether or not the player rejoined.'),
                this.$t('You disconnected: a game in which you disconnected. Teammate DC game: a game in which another player on your team disconnected. Enemy DC game: the same for the enemy team. A game can count in more than one.'),
                this.$t('No-DC game: a game with no disconnect on either team.'),
              ] },
            ] },
            { heading: this.$t('Methods'), body: [
              this.$t('Sessions. All your processed games are ordered by start time, whatever the filters. A new session starts when more than 30 minutes pass between the end of one game and the start of the next. A replay records when the game ended, so each start is that time minus the game length. Games matching the filters are then counted at their position in their session.'),
              this.$t('Win rate and how you played by session position are computed for the 1st to 5th game of a session and for all later games combined. Win rate after a win (or loss) uses every game that follows a win (or loss) within the same session.'),
              this.$t('Drop-off. The summary compares your first two games of a session with your 4th game and later, when each side has at least 10 games. It reports a measure as worse when win rate falls by 5 points or more, fight or objective presence falls by 5 points or more, time dead rises by 2 points or more, deaths rise by 15% or more, or overstaying or being caught first rises by 20% or more; otherwise it reports no drop-off.'),
              this.$t('Time of day and day of week use your browser\'s local time zone, in four-hour blocks. Game length is grouped into under 15, 15-20, 20-25 and 25+ minutes.'),
              this.$t('Disconnects. A leave event counts as a disconnect unless it occurs in the last 30 seconds of the game (the normal end-of-game exit); a later rejoin does not remove it. Games are classed by whether you, another teammate, or an enemy disconnected (a game can be in more than one class), and the win rate is reported for each class and for games with no disconnect at all.'),
            ] },
            { heading: this.$t('Statistical analysis'), body: [
              this.$t('All figures are simple win rates with their game counts. Session effects are confounded with time of day and with who you queue with, so they describe your history rather than establish cause.'),
            ] },
            { heading: this.$t('Limitations'), body: [
              this.$t('Sessions are inferred from processed games only; unprocessed or non-season games in between are invisible and can merge or split sessions.'),
            ] },
          ],
        },

        coaching: {
          title: this.$t('Behavioural coaching signals: definitions, validation against match outcomes, and confidence rating'),
          version: this.$t('Extract v3 · Coaching rules v1 · October 2026'),
          abstract: this.$t('We define a set of behavioural signals derived from fights, deaths, objectives, travel and ability use, compute each player\'s rate of each behaviour, and compare it with the global sample under the same filters. Each signal is validated nightly on the global sample by three tests (an early-game effect on win rate controlling for the early death gap, the consistency of the behaviour across a player\'s games, and its association with win rate beyond deaths per game) which combine into a High, Medium or Low rating. A separate rating reflects how many of the player\'s own games support their value.'),
          sections: [
            { heading: this.$t('Introduction'), body: [
              this.$t('Coaching advice is most useful when it targets behaviours that are both habitual and consequential. Rather than assert which behaviours matter, we measure them and test each against match outcomes, and show how strong the evidence is alongside every number.'),
            ] },
            { heading: this.$t('Reading the tab'), body: [
              this.$t('Each signal shows your value, the global median, your standing and two ratings.'),
              { list: [
                this.$t('You: your rate across all your processed games under the current filters. Count signals are totals divided by games; shares (fight presence, objective presence, unmounted travel) are totals divided by totals; time to first heroic and camp duty are averages of per-game values.'),
                this.$t('Global median: the middle value of the comparison group described under Statistical analysis.'),
                this.$t('Standing: the share of that group doing better or worse than you, taking into account whether lower or higher is better for the signal. Players with exactly your value count as neither; when they are 10% or more of the group, the tied share is shown too.'),
                this.$t('Signal rating (High, Medium, Low): how strong the global evidence is that the behaviour goes with winning or losing. It is the same for every player and is recomputed nightly.'),
                this.$t('Your sample (High, Medium, Low): how many of your own games stand behind your value. It is specific to you and to the filters.'),
                this.$t('Improving, Worse, About the same: whether your last 3 or 5 games differ from your earlier games by more than your usual game-to-game swing.'),
                this.$t('Your last game: your most recent processed game under the filters, each signal against your usual (the average of your earlier games, up to 200) and the global median. Better or Worse means further from your usual than one game normally varies (the standard deviation of your earlier games, with a floor of 1% of the usual); otherwise Typical. Every moment flagged in that game is listed with a link into the replay viewer. The game shown is identified by its end time and match ID, because coaching is rebuilt overnight and a game just played appears the day after it is processed.'),
              ] },
              this.$t('The summary at the top lists up to two signals to work on: those rated Medium or High where more than half of players do better than you, most-behind first (fights a talent tier down is excluded because it mostly reflects the team being behind on levels). It also names your best signal where you are ahead of most players, and notes when fewer than 10 games are behind the read.'),
            ] },
            { heading: this.$t('Data'), shared: true, body: [
              this.$t('Signals are computed nightly for every processed game. They use hero deaths and killers, team levels, objective, camp and structure events, hero positions, move orders, ability commands, the ability mapping (for heroic and mount abilities), and each map\'s bush cells, read from the vision-blocker layer of the map files.'),
            ] },
            { heading: this.$t('Methods'), body: [
              this.$t('Fights. Hero deaths are chained into fights: a death more than 15 seconds after the previous one starts a new fight. Fights with two or more deaths are analyzed; the team with fewer deaths wins the fight. A player was present at a fight if they died in it, were credited with a kill in it, or had any recorded position within 25 map units of the fight\'s centre (the mean death position) between 10 seconds before the first death and the last death.'),
              this.$t('Signal definitions:'),
              { list: [
                this.$t('Overstaying lost fights: deaths that occur when the player\'s team already has at least two more deaths than the enemy in that fight.'),
                this.$t('Missing fights your team lost: lost fights the player was not present for; "costly" when, within 60 seconds of the fight ending, the team conceded a map objective or camp, or lost a structure.'),
                this.$t('Objective presence: the share of the team\'s camp captures and enemy structure destructions at which the player had a position within 30 units from 15 seconds before to 5 seconds after, or was credited with the structure kill.'),
                this.$t('Fights a talent tier down: fights the player took part in while the enemy had reached level 10 (or 20) and the player\'s team had not.'),
                this.$t('Caught first: being the first death of a fight. Picked off alone: a death with no other death within 15 seconds.'),
                this.$t('Fight presence: the share of fights the player was present for.'),
                this.$t('Walking without mounting: the share of travel time spent unmounted, where travel is a second in which the player\'s move-order targets drift at least 15 units over the next 5 seconds outside fighting (within 5 seconds of a basic or heroic ability). Mounted state runs from a mount press until a dismount, attack, cast or death. Games in which no player was ever mounted (for example ARAM) are excluded.'),
                this.$t('Camp duty: on heroes in the top third by camp presence across the global sample (heroes with at least 200 camp captures), the player\'s camp presence minus that hero\'s average.'),
                this.$t('Dying to the same hero again: the third and later deaths in a game to the same enemy hero, counting only deaths with one or two killers.'),
                this.$t('Not adapting to a losing matchup: dying twice to the same enemy hero before 8:00 (one or two killers), then a third time to that hero within 5 minutes of the second death.'),
                this.$t('Caught at a bush: a first or only death of a fight within 3 units of a bush cell.'),
                this.$t('Time to first heroic: seconds from the level-10 talent pick to the first cast of a heroic ability.'),
              ] },
            ] },
            { heading: this.$t('Statistical analysis'), body: [
              this.$t('All validation uses the global sample only. Three tests are computed for each signal every night.'),
              this.$t('Early-game effect. For count signals with a natural early-game version, player-games are split by whether the behaviour occurred in the first 10 minutes. Within strata of the team\'s early death difference (own minus enemy deaths before 10:00, clamped to ±4), the win-rate difference between the two groups is computed and combined as a weighted average, weighting each stratum by the number of player-games showing the behaviour (strata with fewer than 50 player-games in either group are dropped). Stratifying on the early death difference separates the behaviour from how the game was already going.'),
              { formula: this.$t('early effect = Σ_s n_yes,s · (WR_yes,s − WR_no,s) / Σ_s n_yes,s') },
              this.$t('Habit consistency. For players with at least six games, each player\'s games are split by order into odd and even halves; the correlation between the two halves\' averages across players measures how much the signal is a stable habit rather than noise.'),
              this.$t('Association beyond deaths. For players with at least ten games, we compute the correlation between the player\'s average signal value and their win rate, controlling for deaths per game (the most consistent predictor of win rate) by partial correlation:'),
              { formula: this.$t('r_xw·d = (r_xw − r_xd · r_wd) / √((1 − r_xd²)(1 − r_wd²))') },
              this.$t('Signal confidence is High when the association beyond deaths is at least 0.15 in magnitude, the early-game effect is at least 3 points, and consistency is at least 0.2. It is Medium when either of the first two holds, and Low otherwise. Signals without an early-game version (missing costly lost fights, fight presence, fights a talent tier down, time to first heroic, dying to the same hero again, walking without mounting and camp duty) have no early-game effect, so they can be rated Medium at most.'),
              this.$t('Your-sample confidence is High with 30 or more of your games behind the value, Medium with 10-29, and Low below 10. Most signals count all your games; walking without mounting counts only games with mounts and at least 30 seconds of travel, caught at a bush only games on maps with bushes, camp duty only games on strong camp heroes with at least one team camp capture, and time to first heroic only games where a heroic was picked.'),
              this.$t('Progress over recent games ("Are you improving?") compares the mean of your last 3 or 5 games with the mean of your earlier games under the same filters (up to your last 200 games), for each signal rated Medium or High. Because a few games are a small sample, a change is only reported as improving or worse when it exceeds one standard error of a few-game mean, estimated from the spread of your earlier games, and at least 1% of the earlier mean; otherwise it is reported as about the same. At least five earlier games are required. The trend chart shows up to your last 20 games with a rolling average of up to 5 games, starting from the third game.'),
              { formula: this.$t('reported change if |mean(last n) − mean(earlier)| > max(sd(earlier) / √n, 1% · |mean(earlier)|)') },
              this.$t('Your standing is your position in the global distribution under the same filters. We use players with at least 5 games under those filters when there are at least 20 such players, otherwise individual global games (when there are at least 50), and otherwise the unfiltered distribution of players with at least 10 games. Standing is reported as the share of players doing better or worse than you.'),
            ] },
            { heading: this.$t('Limitations'), body: [
              this.$t('These are observational associations; a strong rating means a behaviour reliably accompanies winning or losing, not that changing it alone will change results. Most positions are estimated from orders, which loosens presence and travel measures. We know where bushes are but not what each player could see, so bush deaths are not proven face-checks. The replay contains no damage events, so behaviours such as taking avoidable damage cannot be measured. Ratings change as the sample grows; signals marked Low may move up or down.'),
            ] },
          ],
        },

        stacks: {
          title: this.$t('Parties: win rates with and against parties, and the team behaviours that beat them'),
          version: this.$t('Extract v3 · Coaching rules v1 · October 2026'),
          abstract: this.$t('Using party information recorded in replays, we measure a player\'s win rate by their own party size and by the size of the largest enemy party, compare both with the global sample, and identify team behaviours that distinguish teams that beat a larger enemy party from teams that lose to one.'),
          sections: [
            { heading: this.$t('Introduction'), body: [
              this.$t('Players frequently report that games against parties feel unwinnable. This tab measures how large that effect is for the player and for everyone, and looks for behaviours that teams who overcome it share.'),
            ] },
            { heading: this.$t('Data'), shared: true, body: [
              this.$t('Each player\'s party size comes from the replay\'s lobby data (players in the same party share a party value), as recorded by Heroes Profile: solo, or a party of 2 to 5. Games in which any player\'s party size is not yet known are left out.'),
            ] },
            { heading: this.$t('Methods'), body: [
              this.$t('A team\'s party size is the size of its largest party (1 when every player queued alone). For each of your games we record your own party size, the enemy team\'s largest party, and the party advantage: the enemy\'s largest party minus your team\'s, clamped to ±3.'),
              this.$t('Facing a party means the enemy\'s largest party was 3 or more and larger than your team\'s.'),
              this.$t('How teams beat parties. Among global-sample teams that faced a party, we average each team\'s coaching behaviours per player (solo picks, overstays, being caught first, missed lost fights, fight and objective presence, camps, fights a tier down, bush deaths, unmounted travel and deaths) and compare teams that won with teams that lost.'),
              { formula: this.$t('relative difference = (losers − winners) / losers   (lower is better);   (winners − losers) / losers   (higher is better)') },
              this.$t('You against parties compares your own averages of the same behaviours in games facing a party with your other games.'),
            ] },
            { heading: this.$t('Definitions'), body: [
              { list: [
                this.$t('Team party size: the size of a team\'s largest party. A team with a Duo and three solo players is a Duo; "No party (all solo)" means every player queued alone.'),
                this.$t('Your party size: the party you queued in yourself, which can be smaller than your team\'s largest party. The global row compares players who queued in the same size of party.'),
                this.$t('Difference (win-rate tables): your win rate minus the global win rate, in percentage points.'),
                this.$t('Party advantage: the enemy\'s largest party minus your team\'s, clamped to ±3. Positive means the enemy had the bigger party; Even means both were the same size.'),
                this.$t('Teams that won / Teams that lost: for each team, the per-player average of each behaviour in that game, then averaged over all teams in the group. Values marked % are shares; the rest are counts per player per game. These use every hero even when a hero filter is set, to keep the sample large; game type and map filters apply.'),
                this.$t('Difference (suggestions): the winners\' advantage as a share of the losers\' value, signed so that positive always means the winners did better.'),
                this.$t('You vs parties / You otherwise: your own per-game averages of the same behaviours in games facing a party, and in every other game (including games where your team had the equal or bigger party).'),
              ] },
            ] },
            { heading: this.$t('Statistical analysis'), body: [
              this.$t('Win rates are simple proportions with their game counts. A suggestion is rated High when the relative difference is at least 20% and the smaller of the winning and losing groups contains at least 300 teams, Medium at 10% and 100 teams, and Low otherwise. Only behaviours where the winners did better are listed, largest difference first.'),
            ] },
            { heading: this.$t('Limitations'), body: [
              this.$t('The comparison of winners and losers is not causal: teams that are winning for other reasons also tend to group and die less. Party data identify who queued together, not whether they used voice communication or played regularly as a group. Large parties are uncommon, so the Quad and 5-Stack rows rest on fewer games.'),
            ] },
          ],
        },

        performance: {
          title: this.$t('Match performance: rating each player against the same hero on the same map'),
          version: this.$t('Extract v5 · Coaching rules v1 · October 2026'),
          abstract: this.$t('For one game, we measure each player on combat, survival, teamfights, objectives, positioning, ability use, movement and support, and place every measure among the same hero\'s games on the same map in the global sample that ended with the same result. Each measure is weighted by how strongly it goes with winning on that hero, and the weighted measures combine into a rating per area and an overall rating. The winners\' typical range is shown beside every measure.'),
          sections: [
            { heading: this.$t('Introduction'), body: [
              this.$t('A scoreboard says what happened in a game but not whether it was good for that hero on that map. This section answers that by comparing each player with many other games on the same hero and map, and weighs each number by how much it matters for winning on that hero.'),
            ] },
            { heading: this.$t('Data'), shared: true, body: [
              this.$t('This section uses the game\'s scoreboard (damage, healing, takedowns, deaths, crowd control, experience and more), and from the extract its fights, deaths, objectives and camps, hero positions, ability commands and travel. The measures are computed for the game the moment it is processed, by the same rules the nightly job uses for the global sample.'),
            ] },
            { heading: this.$t('Definitions'), body: [
              { list: [
                this.$t('Counts and amounts are per minute of game (small counts are shown per 10 minutes), so short and long games compare fairly. Shares are of the relevant total (fights, objectives, travel time). Time to first heroic is in seconds. Games under 5 minutes are not rated.'),
                this.$t('Fight, objective and camp presence, overstaying, caught first, picked off alone, dying to the same hero again, caught at a bush, time to first heroic and travel without a mount are defined as on the Coaching tab.'),
                this.$t('Crowd control: seconds of stun, root and silence applied to enemy heroes.'),
                this.$t('Time in the enemy half: the share of the player\'s real (not estimated) positions after the first minute that are closer to the enemy base than to their own. Bases are where each team\'s heroes first appear.'),
                this.$t('Distance from teammates: the average distance, in map units, between the player and the centre of their teammates, from all positions averaged per 5 seconds, when at least two teammates have a position.'),
                this.$t('Ability use: casts per minute of each of the hero\'s basic, heroic, trait and activated abilities.'),
              ] },
            ] },
            { heading: this.$t('Methods'), body: [
              this.$t('Comparison group. For each hero, map and result, the global sample (excluding custom games) gives the distribution of every measure, kept as 21 points at every 5%. When the hero has fewer than 30 such games on the map, the hero\'s games on every map with the same result are used instead, and the section says so.'),
              this.$t('Rating. A measure\'s percentile is where the player\'s value sits in that distribution, by straight-line interpolation between the 5% points; a value equal to several points (often zero) takes the middle of them. The rating is the percentile when more of the measure goes with winning on that hero, and 100 minus it when less does.'),
              this.$t('Weights. For every hero and measure, the correlation between the measure and winning across all the hero\'s sample games gives the direction (its sign) and the weight (its size). Measures with a correlation under 0.05 in size, or from fewer than 100 games, are shown but not rated.'),
              { formula: this.$t('area rating = Σ |r_m| · rating_m / Σ |r_m|      overall = mean of the area ratings') },
              this.$t('Winners usually: the 25th to 75th percentile of the measure in the hero\'s wins on the map (or on every map, as above).'),
            ] },
            { heading: this.$t('Limitations'), body: [
              this.$t('Some measures are partly results of winning rather than causes: a team that is ahead spends more time in the enemy half and destroys more structures. Comparing with games of the same result removes most of that, but not all. Correlations measure association, not cause. Most positions are estimated from orders, which loosens presence and distance measures, and the replay has no damage events, so the quality of individual trades cannot be measured. Distributions and weights are rebuilt nightly as the sample grows.'),
            ] },
          ],
        },

        objectives: {
          title: this.$t('Objectives and bosses: where players are at boss takes and map objectives'),
          version: this.$t('Extract v6 · Objective rules v1 · November 2026'),
          abstract: this.$t('For every boss camp capture we record where each player in the game was over the 20 seconds before it: at the take, dead, at the map objective, defending a lane on their own half, or elsewhere. For games processed with the map\'s objective units in the replay (extract v6 on), we also record whether each player was at each contested map objective, and at the enemy\'s pushing objectives. Each is compared with the global sample under the same filters, and with one match selected, with the player\'s other games on the same hero.'),
          sections: [
            { heading: this.$t('Data'), shared: true, body: [
              this.$t('Boss takes come from the camp captures in every processed game: the capturing team, the time and the camp\'s position. Map objectives come from the objective units in the replay (Immortals, tributes, shrines, seeds, payloads, capture points, nukes, cavalry, captured bosses and more), with when and where each appeared and ended, and its position about every 15 seconds while it moves. Hero positions and deaths are the same as the other tabs. The numbers are worked out overnight, so a game appears here the day after it is processed.'),
            ] },
            { heading: this.$t('Definitions'), body: [
              { list: [
                this.$t('At the take: within 15 units of the boss camp at any position in the 20 s before the capture.'),
                this.$t('Dead: died in the minute before the capture and not at it.'),
                this.$t('On the map objective: within 25 units of a map objective that was up at the capture. In games processed before objective units were in the replay, a map objective event within 30 s of the capture while you were more than 40 units from the camp.'),
                this.$t('Defending a lane: your latest position in the window was in a lane, on your own half of the map. Shown on its own rather than excused, because sometimes holding a lane is worth more than the boss and sometimes it is not.'),
                this.$t('Elsewhere: none of the above.'),
                this.$t('Contested map objective: one either team can take; you were there if within 20 units of it while it was up. Defending: the enemy team\'s pushing objective; you were there if within 25 units of it at any of its recorded positions (5 s either side). Escorting is the same for your own team\'s.'),
              ] },
            ] },
            { heading: this.$t('Limitations'), body: [
              this.$t('Taking bosses goes with winning partly because the team that is ahead takes them, often without everyone. In the global sample, players who were elsewhere when their team took a boss won more often than players who were at it, so being absent from a boss take is not, on its own, a sign of a mistake; the numbers here describe what happened rather than give advice. Positions between exact updates are estimated from move orders. Objective units move only between recorded positions about 15 seconds apart.'),
            ] },
          ],
        },

        positioning: {
          title: this.$t('Positioning: lane use, teamfight position and objective timing from replay positions'),
          version: this.$t('Extract v5 · Positioning rules v1 · November 2026'),
          abstract: this.$t('We measure where a player is during a game in three parts: how they use lanes across the whole game (in early, mid and late phases), where they stand relative to their team when teamfights begin, and how early they reach their team\'s camp captures and structure kills and how often they contest the enemy\'s camps. Each measure is compared with the global sample under the same filters, and with one match selected, with the player\'s other games on the same hero.'),
          sections: [
            { heading: this.$t('Introduction'), body: [
              this.$t('Good positioning is hard to see from a scoreboard. Replays record where heroes are, so we can measure how a player uses the map: whether they keep lanes covered between fights, whether they stand where their hero should when a fight starts, and whether they arrive in time for objectives.'),
            ] },
            { heading: this.$t('Data'), shared: true, body: [
              this.$t('This tab uses hero positions, hero deaths, camp captures and structure kills from each game\'s extract, and three tables built once from the game\'s own map files: each lane\'s minion path (the map script\'s lane waypoints, in walking order from one core to the other), a grid of every map cell within 20 units of a lane with its nearest lane and how far along it the cell is, and each map\'s camp spots (the centre of 50 or more recorded captures). The numbers are worked out overnight, so a game appears here the day after it is processed.'),
            ] },
            { heading: this.$t('Definitions'), body: [
              { list: [
                this.$t('Phases: early is up to 10:00, mid 10:00 to 20:00, late 20:00 on. The first minute is left out.'),
                this.$t('Open time: positions not in a fight (from 10 s before a fight\'s first death to 5 s after its last) and not at base (within 22 units of either core, where every lane meets).'),
                this.$t('In a lane: within 8 units of a lane\'s minion path. At camps: within 10 units of a camp spot. Elsewhere: neither.'),
                this.$t('Laning alone: lane time with no teammate within 15 units in the same 5 seconds.'),
                this.$t('How far up the lane: where along the lane you are, from 0 at your core to 1 at the enemy\'s, averaged over your lane time.'),
                this.$t('Main lane: the lane you spent most lane time in. Lane changes: times your next in-lane position was in a different lane, per 10 minutes.'),
                this.$t('Fight: two or more hero deaths with no more than 15 s between them; you were at it if you died, got credit for a kill, or were within 25 units of where its deaths happened while it ran.'),
                this.$t('Position when a fight starts: your average position over the 10 s before its first death, measured along the line from your team\'s centre to the enemy team\'s centre (teammates at the fight only). Ahead is in map units; front and back of the team need 3 or more teammates there.'),
                this.$t('Arrived late: first within 25 units of the fight\'s deaths only after the first one. Front death: your team\'s furthest-forward death, in a fight where your team lost two or more.'),
                this.$t('Objective arrival: at your team\'s camp captures and enemy structure kills you were at, how long before the capture you were first within 30 units, looking back up to 60 s. Contesting: the share of the enemy team\'s camp captures you were within 30 units of, from 15 s before to 5 s after.'),
              ] },
            ] },
            { heading: this.$t('Methods'), body: [
              this.$t('Laning uses only the game\'s exact positions (position updates, deaths, globe pickups), about one every 13 seconds early in a game, not positions estimated from move orders. The 8-unit lane width was chosen from the data: in the first 10 minutes, the share of exact positions within a given distance of a lane rises steeply up to 8 units and flattens beyond it. Games with fewer than 10 open exact positions in a phase are left out of that phase.'),
              this.$t('Teamfight positions use every position, exact and estimated: players give move orders constantly in fights, so the estimates there are close. Games with fewer than 3 measured fights are left out.'),
              this.$t('Each number is your average over the games matching the filters, next to the global sample\'s average under the same filters. With one hero chosen (or one match), a note says whether standing further forward or back in fights goes with winning on that hero, from the correlation between that measure and winning across the hero\'s global-sample games; that relationship differs by hero (tanks generally want to be in front).'),
            ] },
            { heading: this.$t('Limitations'), body: [
              this.$t('Some of these partly reflect the game rather than the player: a team that is winning spends more time far up its lanes and less time defending them. Map objectives (tributes, shrines, altars and the like) are not included yet, because the replay does not record where or when they start. Exact positions are sparse, so laning numbers from one match are rough. Arriving late to fights goes slightly with winning in the global sample, probably because a team that is ahead chases into fights, so it is shown but not treated as advice.'),
            ] },
          ],
        },

        games: {
          title: this.$t('Processed games: inclusion criteria'),
          version: this.$t('Extract v3 · Coaching rules v1 · October 2026'),
          abstract: this.$t('This list contains every one of your season games that has been processed for Analytics and matches the current filters. Every other tab is computed from exactly this set of games.'),
          sections: [
            { heading: this.$t('Data'), shared: true, body: [
              this.$t('A game appears here once its replay has been processed at the current extract version. Its MMR values, talents and other details come from the site\'s standard match records, the same as Match History.'),
            ] },
          ],
        },
      },
    };
  },
  computed: {
    paper() {
      return this.papers[this.tab];
    },
    // Every paper's Data section starts with how the games are collected and sampled
    sections() {
      return this.paper.sections.map(section => (section.shared ? { heading: section.heading, body: [...this.sharedData, ...section.body] } : section));
    },
  },
};
</script>
