<?php
declare(strict_types=1);

function learner_daily_quest_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;

    try {
        $query = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'learner_daily_quest_days'");
        $query->execute();
        return $ready = (int)$query->fetchColumn() === 1;
    } catch (Throwable) {
        return $ready = false;
    }
}

function learner_daily_quest_catalog(): array
{
    return [
        'early' => [
            [
                'key' => 'early-flag-pattern',
                'title' => 'Finish the fiesta flag',
                'subject' => 'Spot the pattern',
                'duration' => '1 minute',
                'story' => 'Help Deppy finish a colorful flag for the school fair.',
                'prompt' => 'The flag goes star, leaf, star, leaf, star. What comes next?',
                'choices' => ['Leaf', 'Star', 'Sun'],
                'answer' => 0,
                'hint' => 'The star and leaf take turns.',
                'explanation' => 'The pattern repeats star, leaf. A leaf comes after the last star.',
                'reveal' => 'One more leaf completes the flag.',
            ],
            [
                'key' => 'early-market-basket',
                'title' => 'Pack the market basket',
                'subject' => 'Count the fruit',
                'duration' => '1 minute',
                'story' => 'The class is packing fruit for merienda.',
                'prompt' => 'There are 2 apples and 3 bananas. How many fruits are in the basket?',
                'choices' => ['4 fruits', '5 fruits', '6 fruits'],
                'answer' => 1,
                'hint' => 'Count on from two: three, four, five.',
                'explanation' => 'Two apples plus three bananas make five fruits.',
                'reveal' => 'Five fruits are ready for merienda.',
            ],
            [
                'key' => 'early-garden-rows',
                'title' => 'Water the garden rows',
                'subject' => 'Count in groups',
                'duration' => '1 minute',
                'story' => 'Three little garden rows are ready for watering.',
                'prompt' => 'Each row has 2 flowers. How many flowers are there in 3 rows?',
                'choices' => ['5 flowers', '6 flowers', '7 flowers'],
                'answer' => 1,
                'hint' => 'Count two flowers for each row.',
                'explanation' => 'Two flowers in each of three rows make 2 + 2 + 2 = 6.',
                'reveal' => 'All six flowers get a drink.',
            ],
            [
                'key' => 'early-bird-count',
                'title' => 'Count the birds',
                'subject' => 'Add and count',
                'duration' => '1 minute',
                'story' => 'Three birds are on the school fence. One more lands beside them.',
                'prompt' => 'How many birds are on the fence now?',
                'choices' => ['3 birds', '4 birds', '5 birds'],
                'answer' => 1,
                'hint' => 'Start at three and count one more.',
                'explanation' => 'Three birds plus one bird makes four.',
                'reveal' => 'Four birds are ready to sing.',
            ],
            [
                'key' => 'early-shape-pattern',
                'title' => 'Decorate the parol',
                'subject' => 'Shape pattern',
                'duration' => '1 minute',
                'story' => 'A parol border goes circle, triangle, circle, triangle, circle.',
                'prompt' => 'Which shape belongs next?',
                'choices' => ['Circle', 'Triangle', 'Square'],
                'answer' => 1,
                'hint' => 'The circle and triangle take turns.',
                'explanation' => 'A triangle follows each circle in this repeating border.',
                'reveal' => 'The next parol shape is a triangle.',
            ],
            [
                'key' => 'early-rhyme-sun',
                'title' => 'Find the rhyming word',
                'subject' => 'Word sounds',
                'duration' => '1 minute',
                'story' => 'A little sun is looking for a word that sounds like its name.',
                'prompt' => 'Which word rhymes with sun?',
                'choices' => ['Run', 'Bag', 'Cat'],
                'answer' => 0,
                'hint' => 'Say each word aloud. Listen to the ending sound.',
                'explanation' => 'Sun and run end with the same “un” sound.',
                'reveal' => 'Sun and run are a rhyming pair.',
            ],
            [
                'key' => 'early-fish-tank',
                'title' => 'Help the fish find a home',
                'subject' => 'Take away',
                'duration' => '1 minute',
                'story' => 'Seven fish swim in a tank. Two move to a smaller tank.',
                'prompt' => 'How many fish remain in the first tank?',
                'choices' => ['4 fish', '5 fish', '6 fish'],
                'answer' => 1,
                'hint' => 'Take two away from seven.',
                'explanation' => 'Seven minus two leaves five fish.',
                'reveal' => 'Five fish stay together in the first tank.',
            ],
        ],
        'elementary' => [
            [
                'key' => 'elementary-merienda-mixup',
                'title' => 'Solve the merienda mix-up',
                'subject' => 'Ratios',
                'duration' => '2 minutes',
                'story' => 'A recipe uses 2 bananas for 4 servings. Six friends are coming.',
                'prompt' => 'How many bananas make 6 servings?',
                'choices' => ['2 bananas', '3 bananas', '4 bananas'],
                'answer' => 1,
                'hint' => 'Each banana makes two servings.',
                'explanation' => 'Three bananas make six servings because each banana makes two.',
                'reveal' => 'The six plates are ready to serve.',
            ],
            [
                'key' => 'elementary-number-trail',
                'title' => 'Follow the number trail',
                'subject' => 'Number patterns',
                'duration' => '2 minutes',
                'story' => 'A trail marker points to 4, then 8, then 12.',
                'prompt' => 'Which number belongs on the next marker?',
                'choices' => ['14', '16', '20'],
                'answer' => 1,
                'hint' => 'The number goes up by four each time.',
                'explanation' => 'Adding four to 12 gives 16.',
                'reveal' => 'The trail continues at marker 16.',
            ],
            [
                'key' => 'elementary-library-books',
                'title' => 'Help at the library',
                'subject' => 'Subtraction',
                'duration' => '2 minutes',
                'story' => 'A shelf has 15 storybooks. Learners borrow 6.',
                'prompt' => 'How many books stay on the shelf?',
                'choices' => ['8 books', '9 books', '10 books'],
                'answer' => 1,
                'hint' => 'Take 5 from 15, then take 1 more.',
                'explanation' => '15 minus 6 leaves 9 books.',
                'reveal' => 'Nine books are still waiting to be read.',
            ],
            [
                'key' => 'elementary-pizza-share',
                'title' => 'Share the class pizza',
                'subject' => 'Fractions',
                'duration' => '2 minutes',
                'story' => 'A pizza has 12 equal slices for two tables.',
                'prompt' => 'If the slices are shared equally, how many go to each table?',
                'choices' => ['5 slices', '6 slices', '7 slices'],
                'answer' => 1,
                'hint' => 'Split 12 into two equal groups.',
                'explanation' => 'Half of 12 is 6, so each table gets six slices.',
                'reveal' => 'Both tables get the same number of slices.',
            ],
            [
                'key' => 'elementary-garden-border',
                'title' => 'Measure the garden border',
                'subject' => 'Perimeter',
                'duration' => '2 minutes',
                'story' => 'A rectangular garden is 5 meters long and 3 meters wide.',
                'prompt' => 'How many meters of border go all the way around it?',
                'choices' => ['8 meters', '15 meters', '16 meters'],
                'answer' => 2,
                'hint' => 'Add both lengths and both widths.',
                'explanation' => '5 + 3 + 5 + 3 = 16 meters around the garden.',
                'reveal' => 'The garden needs 16 meters of border.',
            ],
            [
                'key' => 'elementary-refill-bottle',
                'title' => 'Read the refill reminder',
                'subject' => 'Main idea',
                'duration' => '2 minutes',
                'story' => 'Mina brings a refillable bottle and fills it at the school station each day.',
                'prompt' => 'What is the main idea of Mina’s story?',
                'choices' => ['Mina likes carrying a heavy bag.', 'Refilling a bottle can reduce single-use bottles.', 'The school station sells new bottles.'],
                'answer' => 1,
                'hint' => 'Think about what Mina does each day and why it matters.',
                'explanation' => 'Mina refills one bottle instead of using a new disposable bottle each day.',
                'reveal' => 'Small daily choices can reduce waste.',
            ],
            [
                'key' => 'elementary-market-change',
                'title' => 'Check the market change',
                'subject' => 'Money',
                'duration' => '2 minutes',
                'story' => 'A learner buys a ₱37 notebook and ₱28 pencils with a ₱100 bill.',
                'prompt' => 'How much change should the learner receive?',
                'choices' => ['₱25', '₱35', '₱45'],
                'answer' => 1,
                'hint' => 'First add the two prices, then subtract from ₱100.',
                'explanation' => 'The items cost ₱65 in all. ₱100 minus ₱65 is ₱35.',
                'reveal' => 'The correct change is ₱35.',
            ],
        ],
        'junior' => [
            [
                'key' => 'junior-headline-detective',
                'title' => 'Headline detective',
                'subject' => 'Read the data',
                'duration' => '3 minutes',
                'story' => 'The school paper is reporting rainfall from three days: Monday 4 mm, Tuesday 12 mm, and Wednesday 7 mm.',
                'prompt' => 'Which headline is supported by the records?',
                'choices' => ['Tuesday had the most rain.', 'Monday had the most rain.', 'Rain fell equally each day.'],
                'answer' => 0,
                'hint' => 'Compare the three measurements.',
                'explanation' => 'Twelve millimeters is greater than four and seven, so Tuesday had the most rain.',
                'reveal' => 'The evidence points to Tuesday’s rainfall.',
            ],
            [
                'key' => 'junior-scoreboard-fix',
                'title' => 'Fix the scoreboard',
                'subject' => 'Multiplication',
                'duration' => '2 minutes',
                'story' => 'A team earns 8 points in each of 6 rounds.',
                'prompt' => 'What is the team’s total score?',
                'choices' => ['42 points', '48 points', '54 points'],
                'answer' => 1,
                'hint' => 'Add eight six times, or multiply 8 by 6.',
                'explanation' => 'Eight points across six rounds gives 8 × 6 = 48 points.',
                'reveal' => 'The corrected scoreboard reads 48.',
            ],
            [
                'key' => 'junior-canteen-receipt',
                'title' => 'Check the canteen receipt',
                'subject' => 'Division',
                'duration' => '3 minutes',
                'story' => 'A class paid ₱360 for 45 equal-price snacks.',
                'prompt' => 'How much did each snack cost?',
                'choices' => ['₱8', '₱9', '₱10'],
                'answer' => 0,
                'hint' => 'Divide ₱360 into 45 equal groups.',
                'explanation' => '₱360 divided by 45 snacks is ₱8 per snack.',
                'reveal' => 'The receipt shows ₱8 for each snack.',
            ],
            [
                'key' => 'junior-equation-repair',
                'title' => 'Repair the missing equation step',
                'subject' => 'Solve for the unknown',
                'duration' => '3 minutes',
                'story' => 'The scoreboard team needs to solve x + 9 = 23 before printing the results.',
                'prompt' => 'What number should replace x?',
                'choices' => ['12', '14', '16'],
                'answer' => 1,
                'hint' => 'Subtract 9 from both sides.',
                'explanation' => '23 minus 9 is 14, so x = 14.',
                'reveal' => 'The scoreboard equation balances at 14.',
            ],
            [
                'key' => 'junior-class-survey',
                'title' => 'Read the class survey',
                'subject' => 'Find the median',
                'duration' => '3 minutes',
                'story' => 'Five learners recorded their reading minutes: 4, 7, 9, 11, and 13.',
                'prompt' => 'What is the median number of minutes?',
                'choices' => ['7 minutes', '9 minutes', '11 minutes'],
                'answer' => 1,
                'hint' => 'The values are already ordered. Find the middle one.',
                'explanation' => 'Nine is the middle of these five ordered values.',
                'reveal' => 'The group’s median reading time is 9 minutes.',
            ],
            [
                'key' => 'junior-seedling-study',
                'title' => 'Review the seedling study',
                'subject' => 'Use evidence carefully',
                'duration' => '3 minutes',
                'story' => 'One seedling near a window grew 5 cm. One in a cupboard grew 1 cm.',
                'prompt' => 'Which conclusion best fits these two observations?',
                'choices' => ['Light may help a seedling grow. More plants should be tested.', 'All plants grow exactly 5 cm beside a window.', 'The cupboard makes every plant stop growing.'],
                'answer' => 0,
                'hint' => 'Use the evidence you have, and notice how many plants were measured.',
                'explanation' => 'These two seedlings suggest a possible link, but more trials are needed for a stronger conclusion.',
                'reveal' => 'Good investigators check a pattern with more evidence.',
            ],
            [
                'key' => 'junior-team-target',
                'title' => 'Plan the team target',
                'subject' => 'Percentages',
                'duration' => '3 minutes',
                'story' => 'A team has a goal to collect 25% of 80 used notebooks.',
                'prompt' => 'How many notebooks make up 25% of the goal?',
                'choices' => ['16 notebooks', '20 notebooks', '25 notebooks'],
                'answer' => 1,
                'hint' => 'Twenty-five percent is one quarter.',
                'explanation' => 'One quarter of 80 is 20.',
                'reveal' => 'Twenty notebooks reach one quarter of the target.',
            ],
        ],
        'senior' => [
            [
                'key' => 'senior-school-fair-printer',
                'title' => 'Choose a school fair printer',
                'subject' => 'Compare costs',
                'duration' => '3 minutes',
                'story' => 'Printer A charges ₱400 plus ₱6 per program. Printer B charges ₱11 per program.',
                'prompt' => 'Which printer costs less for 60 programs?',
                'choices' => ['Printer A at ₱760', 'Printer B at ₱660', 'They cost the same.'],
                'answer' => 1,
                'hint' => 'For A, add ₱400 to 60 groups of ₱6. For B, multiply 60 by ₱11.',
                'explanation' => 'A costs ₱760. B costs ₱660, so B is cheaper by ₱100.',
                'reveal' => 'Printer B gets the 60-program order.',
            ],
            [
                'key' => 'senior-survey-editor',
                'title' => 'Edit the survey headline',
                'subject' => 'Evaluate a claim',
                'duration' => '3 minutes',
                'story' => 'A fictional class poll asked 20 volunteers about a new school garden. Fifteen said they would help.',
                'prompt' => 'Which headline sticks to what the poll shows?',
                'choices' => ['All learners want a school garden.', '15 of 20 volunteers said they would help.', 'The garden is guaranteed to succeed.'],
                'answer' => 1,
                'hint' => 'Keep the group and the count exactly as the poll measured them.',
                'explanation' => 'The poll asked 20 volunteers. It cannot show what every learner thinks or guarantee success.',
                'reveal' => 'The careful headline reports the poll’s actual result.',
            ],
            [
                'key' => 'senior-break-even-printing',
                'title' => 'Find the printing break-even point',
                'subject' => 'Linear models',
                'duration' => '4 minutes',
                'story' => 'Printer A costs ₱400 plus ₱6 per program. Printer B costs ₱11 per program.',
                'prompt' => 'At how many programs do the two printers cost the same?',
                'choices' => ['60 programs', '80 programs', '100 programs'],
                'answer' => 1,
                'hint' => 'Set 400 + 6 × the number equal to 11 × the number.',
                'explanation' => '₱400 + ₱6 × 80 = ₱880. Printer B also costs ₱11 × 80 = ₱880.',
                'reveal' => 'At 80 programs, both quotes are ₱880.',
            ],
            [
                'key' => 'senior-fair-budget',
                'title' => 'Check the fair budget average',
                'subject' => 'Calculate a mean',
                'duration' => '3 minutes',
                'story' => 'Three student groups raised ₱82, ₱86, and ₱92 for their fair booths.',
                'prompt' => 'What is the average amount raised per group, rounded to the nearest centavo?',
                'choices' => ['₱86.00', '₱86.67', '₱87.50'],
                'answer' => 1,
                'hint' => 'Add all three amounts and divide by three.',
                'explanation' => '₱82 + ₱86 + ₱92 = ₱260. Divide by 3 to get ₱86.67 when rounded.',
                'reveal' => 'The average raised per group is about ₱86.67.',
            ],
            [
                'key' => 'senior-school-fair-discount',
                'title' => 'Review the fair discount',
                'subject' => 'Percent change',
                'duration' => '3 minutes',
                'story' => 'A display board costs ₱1,200 before a 15% school fair discount.',
                'prompt' => 'What is the price after the discount?',
                'choices' => ['₱1,020', '₱1,080', '₱1,185'],
                'answer' => 0,
                'hint' => 'Find 15% of ₱1,200, then subtract that amount.',
                'explanation' => 'The discount is ₱180. ₱1,200 minus ₱180 is ₱1,020.',
                'reveal' => 'The discounted display board costs ₱1,020.',
            ],
            [
                'key' => 'senior-poll-sample',
                'title' => 'Check the poll sample',
                'subject' => 'Evaluate a sample',
                'duration' => '3 minutes',
                'story' => 'A poll about a new school club asked 40 volunteers. Thirty said they were interested.',
                'prompt' => 'What can the poll safely report?',
                'choices' => ['Every learner will join the club.', '30 of the 40 volunteers said they were interested.', 'The club will have exactly 30 members.'],
                'answer' => 1,
                'hint' => 'Report what this sample said without extending it to people who were not asked.',
                'explanation' => 'The poll describes the 40 volunteers. It does not show what all learners will do.',
                'reveal' => 'A careful report names the people who were surveyed.',
            ],
            [
                'key' => 'senior-fair-raffle',
                'title' => 'Check the fair raffle odds',
                'subject' => 'Probability',
                'duration' => '3 minutes',
                'story' => 'A raffle box has 5 blue tickets and 3 red tickets. Each ticket has the same chance of being drawn.',
                'prompt' => 'What is the probability of drawing a blue ticket?',
                'choices' => ['3/8', '5/8', '5/3'],
                'answer' => 1,
                'hint' => 'Count the blue tickets, then divide by all the tickets.',
                'explanation' => 'Five of the eight tickets are blue, so the chance is 5/8.',
                'reveal' => 'There are five blue chances out of eight total.',
            ],
        ],
    ];
}

function learner_daily_quest_grade_band(string $gradeLevel): string
{
    $normalized = mb_strtolower(trim($gradeLevel));
    if (str_contains($normalized, 'kinder') || preg_match('/\A(?:kg|k)\z/', $normalized)) return 'early';
    if (preg_match('/\b(\d{1,2})\b/', $normalized, $matches)) {
        $grade = (int)$matches[1];
        if ($grade <= 2) return 'early';
        if ($grade <= 6) return 'elementary';
        if ($grade <= 10) return 'junior';
        if ($grade <= 12) return 'senior';
    }
    return 'elementary';
}

function learner_daily_quest_collection(int $stampCount): array
{
    $rewards = ['Fiesta flag', 'Garden story', 'School paper front page'];
    $unlockedPages = intdiv(max(0, $stampCount), 3);

    return [
        'unlocked' => $unlockedPages > 0,
        'page_count' => $unlockedPages,
        'progress' => max(0, $stampCount) % 3,
        'reward_name' => $unlockedPages > 0 ? $rewards[($unlockedPages - 1) % count($rewards)] : '',
    ];
}

function learner_daily_quest_definition(PDO $pdo, int $learnerId, string $date): array
{
    $profileQuery = $pdo->prepare('SELECT grade_level FROM learner_profiles WHERE user_id = ? LIMIT 1');
    $profileQuery->execute([$learnerId]);
    $gradeLevel = (string)($profileQuery->fetchColumn() ?: '');
    $band = learner_daily_quest_grade_band($gradeLevel);
    $catalog = learner_daily_quest_catalog();
    $quests = $catalog[$band];
    $dayNumber = intdiv((int)(new DateTimeImmutable($date, new DateTimeZone('Asia/Manila')))->format('U'), 86400);
    $selected = $quests[($dayNumber + $learnerId) % count($quests)];

    return ['quest' => $selected, 'grade_band' => $band];
}

function learner_daily_quest_recovery_available(PDO $pdo, int $learnerId, string $date): bool
{
    if (!learner_streak_schema_ready($pdo)) return false;

    $today = new DateTimeImmutable($date, new DateTimeZone('Asia/Manila'));
    $yesterday = $today->modify('-1 day')->format('Y-m-d');
    $lastActivity = $pdo->prepare('SELECT activity_date FROM learner_streak_engagement_days WHERE learner_user_id = ? AND activity_date < ? ORDER BY activity_date DESC LIMIT 1');
    $lastActivity->execute([$learnerId, $date]);
    $lastActivityDate = $lastActivity->fetchColumn();
    if ($lastActivityDate === false || $lastActivityDate === null || (string)$lastActivityDate === $yesterday) return false;

    $recentRecovery = $pdo->prepare("SELECT 1 FROM learner_daily_quest_days WHERE learner_user_id = ? AND streak_repaired = 1 AND quest_date >= ? LIMIT 1");
    $recentRecovery->execute([$learnerId, $today->modify('-6 days')->format('Y-m-d')]);
    return !$recentRecovery->fetchColumn();
}

function learner_daily_quest_context(PDO $pdo, int $learnerId): array
{
    $date = learner_streak_today()->format('Y-m-d');
    $base = [
        'ready' => learner_daily_quest_schema_ready($pdo),
        'date' => $date,
        'quest' => null,
        'grade_band' => 'elementary',
        'completed' => false,
        'streak_repaired' => false,
        'streak_recovery_available' => false,
        'stamp_count' => 0,
        'attempt_count' => 0,
    ];
    if (!$base['ready'] || $learnerId < 1) return $base;

    $definition = learner_daily_quest_definition($pdo, $learnerId, $date);
    $quest = $definition['quest'];
    $ensure = $pdo->prepare("INSERT IGNORE INTO learner_daily_quest_days (learner_user_id, quest_date, quest_key) VALUES (?, ?, ?)");
    $ensure->execute([$learnerId, $date, $quest['key']]);

    $stateQuery = $pdo->prepare('SELECT quest_key, status, attempt_count, streak_repaired FROM learner_daily_quest_days WHERE learner_user_id = ? AND quest_date = ? LIMIT 1');
    $stateQuery->execute([$learnerId, $date]);
    $state = $stateQuery->fetch(PDO::FETCH_ASSOC);
    if ($state) {
        foreach (learner_daily_quest_catalog() as $bandQuests) {
            foreach ($bandQuests as $candidate) {
                if ($candidate['key'] === $state['quest_key']) {
                    $quest = $candidate;
                    break 2;
                }
            }
        }
    }

    $stampQuery = $pdo->prepare("SELECT COUNT(*) FROM learner_daily_quest_days WHERE learner_user_id = ? AND status = 'completed'");
    $stampQuery->execute([$learnerId]);
    $base['quest'] = $quest;
    $base['grade_band'] = $definition['grade_band'];
    $base['completed'] = ($state['status'] ?? '') === 'completed';
    $base['streak_repaired'] = (int)($state['streak_repaired'] ?? 0) === 1;
    $base['streak_recovery_available'] = !$base['completed'] && learner_daily_quest_recovery_available($pdo, $learnerId, $date);
    $base['stamp_count'] = (int)$stampQuery->fetchColumn();
    $base['collection'] = learner_daily_quest_collection($base['stamp_count']);
    $base['attempt_count'] = (int)($state['attempt_count'] ?? 0);
    return $base;
}

function learner_daily_quest_complete(PDO $pdo, int $learnerId, string $date, bool $guided): array
{
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();

    try {
        $stateQuery = $pdo->prepare('SELECT status, attempt_count, streak_repaired FROM learner_daily_quest_days WHERE learner_user_id = ? AND quest_date = ? LIMIT 1 FOR UPDATE');
        $stateQuery->execute([$learnerId, $date]);
        $state = $stateQuery->fetch(PDO::FETCH_ASSOC);
        if (!$state) throw new DomainException('Today’s quest could not be found. Refresh the page and try again.');

        if ((string)$state['status'] !== 'completed') {
            $recoveryAvailable = learner_daily_quest_recovery_available($pdo, $learnerId, $date);
            $previousDate = null;
            $previousStreak = 0;
            if ($recoveryAvailable) {
                $lastActivityQuery = $pdo->prepare('SELECT activity_date FROM learner_streak_engagement_days WHERE learner_user_id = ? AND activity_date < ? ORDER BY activity_date DESC LIMIT 1');
                $lastActivityQuery->execute([$learnerId, $date]);
                $previousDate = $lastActivityQuery->fetchColumn();
                if ($previousDate !== false && $previousDate !== null) {
                    learner_streak_ensure_summary($pdo, $learnerId);
                    $priorStateQuery = $pdo->prepare('SELECT current_streak, last_activity_date FROM learner_streaks WHERE learner_user_id = ? FOR UPDATE');
                    $priorStateQuery->execute([$learnerId]);
                    $priorState = $priorStateQuery->fetch(PDO::FETCH_ASSOC) ?: [];
                    $previousStreak = (string)($priorState['last_activity_date'] ?? '') === (string)$previousDate
                        ? (int)($priorState['current_streak'] ?? 0)
                        : learner_streak_chain_length($pdo, $learnerId, (string)$previousDate);
                }
            }

            learner_streak_record_activity($pdo, $learnerId);
            $repaired = false;
            if ($recoveryAvailable && $previousStreak > 0) {
                $stateQuery = $pdo->prepare('SELECT longest_streak FROM learner_streaks WHERE learner_user_id = ? FOR UPDATE');
                $stateQuery->execute([$learnerId]);
                $longest = (int)$stateQuery->fetchColumn();
                $restoredStreak = $previousStreak + 1;
                $pdo->prepare('UPDATE learner_streaks SET current_streak = ?, longest_streak = ?, last_activity_date = ?, updated_at = CURRENT_TIMESTAMP WHERE learner_user_id = ?')
                    ->execute([$restoredStreak, max($longest, $restoredStreak), $date, $learnerId]);
                $repaired = true;
            }

            $pdo->prepare("UPDATE learner_daily_quest_days SET status = 'completed', streak_repaired = ?, completed_at = CURRENT_TIMESTAMP, attempt_count = attempt_count + ? WHERE learner_user_id = ? AND quest_date = ?")
                ->execute([$repaired ? 1 : 0, $guided ? 0 : 1, $learnerId, $date]);
        }

        $stateQuery = $pdo->prepare('SELECT streak_repaired FROM learner_daily_quest_days WHERE learner_user_id = ? AND quest_date = ? LIMIT 1');
        $stateQuery->execute([$learnerId, $date]);
        $repaired = (int)$stateQuery->fetchColumn() === 1;
        $stampQuery = $pdo->prepare("SELECT COUNT(*) FROM learner_daily_quest_days WHERE learner_user_id = ? AND status = 'completed'");
        $stampQuery->execute([$learnerId]);
        $stampCount = (int)$stampQuery->fetchColumn();
        $streak = learner_streak_schema_ready($pdo) ? learner_streak_current_days($pdo, $learnerId) : 0;
        if ($ownsTransaction) $pdo->commit();

        return [
            'completed' => true,
            'guided' => $guided,
            'streak_repaired' => $repaired,
            'streak_days' => $streak,
            'streak_available' => learner_streak_schema_ready($pdo),
            'stamp_count' => $stampCount,
            'collection' => learner_daily_quest_collection($stampCount),
        ];
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
