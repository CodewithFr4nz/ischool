# Daily Streak quests for K–12 learners

**Recommendation.** Replace the maintenance panel with **Today's Quest**, an optional, ungraded puzzle that takes roughly one to four minutes. Give the learner a reason to play even with a healthy streak. A child might complete a picture pattern to finish a festival banner. A teenager might check a headline before the school paper goes to print. The answer should change something the learner can see. After a missed stretch, the same puzzle can help the learner recover their streak.

## What the portal does today

The learner dashboard records one activity day per Asia/Manila date. Assessment answers, assignment/project work, and opened learning resources also count, with all activity on the same day deduplicated. The Daily Streak page shows the current streak and classroom rankings. Completing today's quest records activity and can restore the saved streak after a gap.

Relevant project files are `dashboard.php`, `pages/learner/learner_streak.php`, `includes/learner_streaks.php`, and `database/migrate_learner_streaks.sql`.

## First version now in the project

- The learner dashboard has a desktop streak card beside **Today's Quest** and a mobile quest card below the streak count. The Daily Streak page also has the same playable quest.
- Kindergarten to Grade 2, Grades 3–6, Grades 7–10, and Grades 11–12 get separate, hand-written question rotations. Today's quest stays assigned to the learner and Manila calendar date across devices.
- Each band currently has seven questions, so the same learner sees a different question each day of the week. Grow each band to at least 14 questions before the two-week classroom pilot.
- Learners can retry with a hint or request a worked solution. Completion saves one stamp for the date and displays a short explanation and story reveal.
- After a missed stretch, a completed quest can restore the prior streak once in seven calendar days.
- Run `database/migrate_learner_daily_quests.sql` after `database/migrate_learner_streaks.sql`, then run `database/migrate_learner_streak_engagement.sql` after the learner assessment and classroom task migrations. It carries forward existing activity days, including dashboard visits. The question bank currently contains English language math, reading, and data questions. Teacher-reviewed language packs and curriculum-matched sets remain part of the rollout.

## What other learning platforms do

| Platform or study | What the source describes | What iSchool can borrow |
| --- | --- | --- |
| Duolingo | Its daily quests start with an easier goal. Duolingo also describes moving monthly rewards to quest completions after learners could accumulate XP in a late burst. [Duolingo's quest design](https://blog.duolingo.com/time-spent-learning-well/) | Make the first move obvious. Give one stamp for the day's completed puzzle so repeated taps cannot buy extra progress. |
| Khan Academy Kids | Young children can hear a story read aloud, follow highlighted words, and answer questions about what happens. [Early reading activities](https://www.khanacademy.org/kids/ela) | Let beginning readers replay a short prompt, tap a picture, and see the story continue. Design the main idea to work with the sound off, too. |
| Prodigy Math | Answering a math question powers the learner's next move in a fantasy game. Quests and collections give that move a purpose in the game world. [Prodigy's game guide](https://www.prodigygame.com/main-en/blog/what-is-prodigy-math-game) | Build the problem into the action. A correct tile repairs the banner or a correct order reveals the next story panel. A single illustration with two states is enough. |
| Khan Academy | Mastery Challenges revisit previously studied math skills in short sets. [How Mastery Challenges work](https://support.khanacademy.org/hc/en-us/articles/360037494231-What-are-Mastery-Challenges) | Bring a familiar skill back later in a fresh puzzle. Start with skills teachers confirm the pilot class has covered. |
| Digital Inquiry Group | Civic Online Reasoning asks students to compare sources and evaluate evidence for claims. [Example classroom tasks](https://cor.inquirygroup.org/blog/print-materials/) | Give older learners a role with a decision to make. A student editor can decide which headline the available evidence supports. |

There is also classroom evidence for the practice inside a quest. McDermott and colleagues found that brief quizzes with correct-answer feedback improved later exam performance on the material studied in seventh-grade science and high-school history. This supports bringing back a skill and explaining the answer. Whether learners enjoy the story or return for the stamp is a separate question for the iSchool pilot. [Original classroom study](https://pubmed.ncbi.nlm.nih.gov/24274234/)

## What learners could play

These are original concepts for teacher review and expansion. The live bank contains one multiple-choice puzzle per day. The bands guide its tone and difficulty. Durations are design estimates, and learners can take as long as they need.

| Learners | Featured quest | Another day in the rotation | Typical time |
| --- | --- | --- | --- |
| Kindergarten | **Finish the fiesta flag.** A string repeats star, leaf, star, leaf, star. Tap the leaf to hang the last flag and see the finished pattern. Use different outlines so the child can play in grayscale. | **Pack the picnic.** A picture shows three children. Choose the tray with one cup for each child, then see each receive a cup. | 1 minute |
| Grades 1–2 | **The mixed-up komiks.** Tap three panels in story order so a child can plant a seed, water it, and discover a sprout. Reveal the comic with its final speech bubble. | **Market basket.** Pick two pictured items whose prices total ₱10. The receipt shows the addition. Start with picture counting for emerging readers. | 1–2 minutes |
| Grades 3–6 | **Merienda mix-up.** A recipe for four uses two bananas. Make enough for six friends. Choose a quantity, then see three bananas split into six equal servings. | **Lost-and-found detective.** Read two Filipino or English clues and select the owner whose description fits both. Reveal the clue that rules out the closest alternative. | 2–3 minutes |
| Grades 7–10 | **Headline detective.** A school paper has rainfall records for Monday through Friday. Choose which headline the data supports, then select the two entries that back it up. Reveal the printed front page. | **Fix the scoreboard.** Inspect a fictional team's score calculation, tap the first incorrect step, then pick the correction and see the score update. | 2–4 minutes |
| Grades 11–12 | **School fair buyer.** A printer offers ₱400 setup plus ₱6 per program. Another charges ₱11 each. Choose a printer for 60 copies, then reconsider for 100. Compare the two receipts and discover why both quotes come to ₱880 at 80 copies. | **Before you publish.** Two fictional posts cite the same survey. Pick the headline the sample supports and the detail that limits the conclusion. Reveal the editor's note. | 3–4 minutes |

**What the live Grade 5 quest looks like.** The card shows “Solve the merienda mix-up,” the recipe setup, and a one-step question. If the learner picks four bananas, it offers a hint and lets them try again. Choosing three explains the ratio, changes the scene to its solved state, and adds today's stamp. The learner can request a worked solution if they get stuck.

## Desktop and mobile placement

Both layouts open the same iSchool quest on the learner dashboard and the Daily Streak page. iSchool supplies the puzzles and saves completion to the learner's account. Duolingo, Prodigy, and Khan Academy serve as design references.

| Layout | How the learner reaches the quest | Where the puzzle appears |
| --- | --- | --- |
| Desktop | Open the learner dashboard or select **Daily Streak** in the sidebar. | The dashboard shows the current streak beside **Today's Quest**. The Daily Streak page also shows the playable quest beside classroom rankings. |
| Mobile | Open the learner dashboard or tap its **Daily Streak** card. | The dashboard stacks the streak and playable quest. The Daily Streak page stacks the streak, playable quest, and rankings. Keep choices and feedback in a single column with large tap targets. |

The same date's quest and completion state load on either device. Completing it on both devices awards one stamp for that date.

## Rules for the task panel

| When the learner opens the page | What the panel offers |
| --- | --- |
| First visit or active streak | Show one grade-appropriate puzzle, its estimated duration, and answer choices. Completing learning work or opening a resource earns the day's activity. |
| A streak has ended | Let the learner complete the regular quest to restore the previous streak. Allow one recovery per seven calendar days, measured between recovery dates. |
| Recovery already used within seven days | Welcome the learner back with today's regular puzzle. Keep all previously earned stamps available. |
| Today's quest already completed | Show the result, its explanation, and the earned stamp. Let the learner replay for practice. |
| Grade is missing or class records conflict | Offer a choice of a picture, word, or logic puzzle from a small reviewed starter set. The choice applies to this activity only. |

**Streak rule.** A dashboard visit, assessment answer, saved or submitted assignment/project work, opened learning resource, or completed recovery quest earns one activity day. Multiple actions on the same Manila date count once. For example, a learner completes classwork Monday and Tuesday, then returns Thursday after missing one or more days. Completing Thursday's recovery quest restores the prior count and adds Thursday as today's activity. Friday's qualifying activity increases it again. A recovery is available once per seven calendar days.

**Reward and replay.** A learner earns one private stamp per Manila date for finishing the puzzle, including guided completion. Three stamps on any three dates reveal a themed album page. There is no expiry. Younger learners can collect illustrated scenes. Older learners can collect school-paper covers or design postcards. The classroom leaderboard continues to use the common streak-day calculation. Quest scores, hints, and retry counts stay private.

**Mobile and language.** Fit each step on a small phone with large, labeled tap targets. Support keyboard choices and tap-to-order as an alternative to dragging. Use optional read-aloud for early readers, a replay button, and a still image or text equivalent for every reveal. Serve text and small local illustrations first, and load sound on request. Save each answered step so an interrupted connection can resume after the server acknowledges it. Have local teachers review wording and select the classroom language for each pack.

## Pilot and implementation

1. **Prepare two pilot packs.** Start with Grade 2 and Grade 8 to test an emerging reader and a secondary-school reader. Pick two familiar skills per class with the participating teachers. Prepare 14 dated puzzles per grade for a two-week pilot, including weekends, using picture or text selection, tap-to-order, and a choice followed by a reason. Vary the scene and bring a previously practiced skill back several days later. For each puzzle, store the grade, subject, skill, language, prompt, answer, hint, explanation, and reveal. The project team drafts the packs and a grade-level teacher reviews them once before the pilot. Check the skills against the guide the school uses. [DepEd K–10 guides](https://www.deped.gov.ph/revised-k-to-10-curriculum/) · [DepEd senior high school guides](https://www.deped.gov.ph/strengthened-shs-program/)
2. **Build one playable panel.** Put the quest in the existing task panel. Assign a stable puzzle per learner and local date, save progress between visits, and reveal a hint after an incorrect attempt. Let the learner retry or work through the solution. Award the stamp on completion. Leave graded assignments and the gradebook outside the quest flow.
3. **Connect recovery and verify the counts.** Store quest completion and repaired dates separately from qualifying activity history. Use the dated history to find the pre-gap streak before today's quest records activity. Record completion, today's activity, any eligible repair, and the updated streak summary together. Enforce a single completion reward per learner and day and one recovery per seven days. Use the same effective count for the dashboard, streak page, classroom rankings, and personal best. Check assessment answers, assignment/project saves, resource opens, repeated submissions from two tabs, multiple missed days, the seven-day limit, historical submission days, direct entry, and a return around Manila midnight. A puzzle finished after midnight should show its original day's practice result and offer the new day's quest. Award a dated stamp or recovery only for a quest completed on its assigned date.
4. **Pilot for two weeks and decide what to expand.** Observe a few learners in each class playing on phones, including a sound-off session. Record how many learners see the card, start, finish, and voluntarily return on a different day. Ask “Which puzzle would you play again?” and offer a later, ungraded question using the same skill in a new example. Suggested expansion criteria are at least 4 in 5 starters finishing, at least half of finishers choosing to play on another day among those with another opportunity, and accurate streak counts in every recovery check. Review each grade separately, alongside learner comments, recall on the follow-up question, and teacher preparation time.
5. **Expand in grade-level packs.** Revise any activity that learners abandon or misunderstand. Then add Kindergarten, upper elementary, and senior high pilots, followed by the remaining grades as teachers approve suitable content. Use the activity learners ask to replay as the basis for the next pack.
