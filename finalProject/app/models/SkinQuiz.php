<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - Database queries and the rules for stock, orders, returns, dashboard and skin quiz.
 *
 * Independently developed:
 * - Built on the weekly lab outline code and refactored into this MVC structure.
 * - Business rules and skin quiz rules agreed with the owner.
 * - Changes needed for the school server database (no views), product data and testing.
 */
declare(strict_types=1);

/*
 * SkinQuiz.php: the skin quiz, the routine builder and the owner's product tags.
 *
 * How a recommendation is made (every rule is written here, so it can be explained to a customer):
 *   1. Only active products with stock are considered.
 *   2. ALLERGY EXCLUSION: a product tagged with an ingredient the customer avoids is never shown.
 *      Sensitive skin avoids fragrance automatically; pregnancy or breastfeeding avoids retinoids.
 *   3. SKIN TYPE: a product tagged for other skin types only is left out. Untagged means "all skin types".
 *   4. SCORE: +3 made for your skin type, +1 suits all skin types, +2 for each concern it helps, +2 for your goal.
 *   5. ROUTINE: the best product for each step (cleanse, serum, body, optional supplement).
 *      A serum must help with at least one chosen concern or goal; with no concern or goal, any suitable serum can be shown.
 *   6. INGREDIENT CONFLICTS: two products that should not be used together never go into the same routine.
 */
final class SkinQuiz
{
    public const MAX_CONCERNS = 3;                           // customers may tick up to three concerns

    /** The routine steps, in order. Each step takes products from these category slugs. */
    public const STEPS = [
        ['key' => 'cleanse', 'title' => 'Step 1: Cleanse', 'categories' => ['face-care'], 'picks' => 1],
        ['key' => 'treat', 'title' => 'Step 2: Treat with a serum', 'categories' => ['serums'], 'picks' => 2, 'needs_match' => true],
        ['key' => 'body', 'title' => 'Step 3: Moisturise your body', 'categories' => ['lotions', 'body-oils'], 'picks' => 1],
        ['key' => 'extra', 'title' => 'Optional: from the inside', 'categories' => ['supplements'], 'picks' => 1],
    ];

    /** Ingredient pairs that must not be in the same routine (they can irritate the skin together). */
    public const CONFLICTS = [
        ['retinoids', 'acids'],
    ];

    /** All quiz options from the database, grouped by type: skin_type, concern, goal, ingredient_flag. */
    public static function attributes(): array
    {
        $grouped = ['skin_type' => [], 'concern' => [], 'goal' => [], 'ingredient_flag' => []];
        foreach (Database::all('SELECT id, type, name, slug FROM skin_attributes ORDER BY type, name') as $row) {
            $grouped[$row['type']][] = $row;
        }
        return $grouped;
    }

    /**
     * I read the quiz answers from the address bar and keep only values that exist in the database.
     * Anything typed or tampered with is simply dropped, so it can never reach a query.
     */
    public static function readAnswers(array $get, array $attributes): array
    {
        $slugsOf = static fn (string $type): array => array_column($attributes[$type], 'slug');
        $one = static function (mixed $value, array $allowed): string {
            $value = is_string($value) ? trim($value) : '';
            return in_array($value, $allowed, true) ? $value : '';
        };
        $many = static function (mixed $values, array $allowed, int $max): array {
            if (!is_array($values)) {
                return [];
            }
            $clean = array_values(array_unique(array_filter(
                array_map(static fn ($v) => is_string($v) ? trim($v) : '', $values),
                static fn (string $v) => in_array($v, $allowed, true)
            )));
            return array_slice($clean, 0, $max);
        };
        return [
            'skin' => $one($get['skin'] ?? '', $slugsOf('skin_type')),
            'concerns' => $many($get['concerns'] ?? [], $slugsOf('concern'), self::MAX_CONCERNS),
            'goal' => $one($get['goal'] ?? '', $slugsOf('goal')),
            'avoid' => $many($get['avoid'] ?? [], $slugsOf('ingredient_flag'), 20),
            'pregnant' => ($get['pregnant'] ?? '') === '1',
        ];
    }

    /**
     * I build the routine for these answers.
     * @return array{steps: array<int, array<string, mixed>>, notes: array<int, string>, avoided: array<int, string>}
     */
    public static function recommend(array $answers, array $attributes): array
    {
        $names = array_column(array_merge(...array_values($attributes)), 'name', 'slug'); // slug => readable name

        // Rule 2: what this customer must avoid, and why
        $avoid = $answers['avoid'];
        $notes = [];
        if ($answers['skin'] === 'sensitive' && isset($names['fragrance']) && !in_array('fragrance', $avoid, true)) {
            $avoid[] = 'fragrance';
            $notes[] = 'Your routine is fragrance-free because you have sensitive skin.';
        }
        if ($answers['pregnant'] && isset($names['retinoids']) && !in_array('retinoids', $avoid, true)) {
            $avoid[] = 'retinoids';
            $notes[] = 'Retinoids are left out because you are pregnant or breastfeeding. Please check any new product with your doctor or midwife.';
        }

        // Rule 1 and 3: every candidate with its tags and score
        $candidates = [];
        foreach (self::sellableProducts() as $p) {
            $tags = $p['tags'];
            $flags = array_values(array_intersect($tags, array_column($attributes['ingredient_flag'], 'slug')));
            if (array_intersect($flags, $avoid)) {
                continue;                                    // allergy exclusion
            }
            $types = array_values(array_intersect($tags, array_column($attributes['skin_type'], 'slug')));
            $reasons = [];
            $score = 0;
            $matches = 0;                                    // how many concerns or goals it helps with
            if (!$types) {
                $score += 1;
                $reasons[] = 'Suits all skin types';
            } elseif (in_array($answers['skin'], $types, true)) {
                $score += 3;
                $reasons[] = 'Made for ' . strtolower($names[$answers['skin']]) . ' skin';
            } else {
                continue;                                    // tagged only for other skin types
            }
            foreach ($answers['concerns'] as $concern) {
                if (in_array($concern, $tags, true)) {
                    $score += 2;
                    $matches++;
                    $reasons[] = 'Helps with ' . strtolower($names[$concern]);
                }
            }
            if ($answers['goal'] !== '' && in_array($answers['goal'], $tags, true)) {
                $score += 2;
                $matches++;
                $reasons[] = 'Supports ' . strtolower($names[$answers['goal']]);
            }
            $p['score'] = $score;
            $p['matches'] = $matches;
            $p['reasons'] = $reasons;
            $p['flags'] = $flags;
            $candidates[] = $p;
        }
        usort($candidates, static fn ($a, $b) => [$b['score'], $a['name']] <=> [$a['score'], $b['name']]); // best first

        // Rule 5 and 6: fill each step, skipping anything that conflicts with what is already chosen
        $askedForHelp = $answers['concerns'] || $answers['goal'] !== '';
        $chosenFlags = [];
        $steps = [];
        foreach (self::STEPS as $step) {
            $picked = [];
            foreach ($candidates as $p) {
                if (count($picked) >= $step['picks']) {
                    break;
                }
                if (!in_array($p['category_slug'], $step['categories'], true) || self::conflicts($p['flags'], $chosenFlags)) {
                    continue;                                // wrong step, or clashes with something already chosen
                }
                if (!empty($step['needs_match']) && $askedForHelp && $p['matches'] === 0) {
                    continue;                                // a serum must target what the customer asked for
                }
                $picked[] = $p;
                $chosenFlags = array_merge($chosenFlags, $p['flags']);
            }
            $steps[] = $step + ['products' => $picked];
        }

        // Usage notes that follow from the chosen ingredients
        if (in_array('vitamin-c', $chosenFlags, true) && in_array('retinoids', $chosenFlags, true)) {
            $notes[] = 'Use the vitamin C serum in the morning and the retinoid at night, not at the same time.';
        }
        if (array_intersect(['vitamin-c', 'retinoids', 'acids'], $chosenFlags)) {
            $notes[] = 'Wear sunscreen every day with this routine, because some of these ingredients make skin more sensitive to the sun.';
        }

        $avoidedNames = array_map(static fn ($f) => strtolower(str_replace('Contains ', '', $names[$f] ?? $f)), $avoid);
        return ['steps' => $steps, 'notes' => $notes, 'avoided' => $avoidedNames];
    }

    /** True when any of these flags clashes with a flag already in the routine. */
    private static function conflicts(array $flags, array $chosen): bool
    {
        foreach (self::CONFLICTS as [$a, $b]) {
            if ((in_array($a, $flags, true) && in_array($b, $chosen, true)) || (in_array($b, $flags, true) && in_array($a, $chosen, true))) {
                return true;
            }
        }
        return false;
    }

    /** Active products with at least one size or shade in stock, with their lowest price, category and tags. */
    private static function sellableProducts(): array
    {
        $rows = Database::all(
            "SELECT p.id, p.name, p.slug, p.image_path, c.slug AS category_slug, MIN(v.price) AS price_from,
                    (SELECT GROUP_CONCAT(a.slug) FROM product_skin_attributes psa
                       JOIN skin_attributes a ON a.id = psa.attribute_id WHERE psa.product_id = p.id) AS tag_list
               FROM products p
               JOIN categories c ON c.id = p.category_id
               JOIN product_variants v ON v.product_id = p.id AND v.is_active = 1
               JOIN (SELECT sb2.variant_id, SUM(sb2.qty_remaining) AS available_qty FROM stock_batches sb2 WHERE sb2.qty_remaining > 0 AND (sb2.expiry_date IS NULL OR sb2.expiry_date >= CURRENT_DATE) GROUP BY sb2.variant_id) s ON s.variant_id = v.id AND s.available_qty > 0
              WHERE p.is_active = 1
              GROUP BY p.id, p.name, p.slug, p.image_path, c.slug"
        );
        foreach ($rows as &$row) {
            $row['tags'] = $row['tag_list'] ? explode(',', (string) $row['tag_list']) : [];
        }
        return $rows;
    }

    // ===================== OWNER: PRODUCT TAGS =====================

    /** The attribute ids this product is tagged with. */
    public static function tagIds(int $productId): array
    {
        return array_map('intval', array_column(
            Database::all('SELECT attribute_id FROM product_skin_attributes WHERE product_id = :pid', ['pid' => $productId]),
            'attribute_id'
        ));
    }

    /** I replace a product's tags. Ids that are not real attributes are ignored. */
    public static function saveTags(int $productId, array $attributeIds): void
    {
        $valid = array_map('intval', array_column(Database::all('SELECT id FROM skin_attributes'), 'id'));
        $ids = array_values(array_intersect(array_unique(array_map('intval', $attributeIds)), $valid));

        $pdo = Database::pdo();
        $pdo->beginTransaction();                            // all or nothing: never half the tags
        try {
            Database::run('DELETE FROM product_skin_attributes WHERE product_id = :pid', ['pid' => $productId]);
            foreach ($ids as $id) {
                Database::run(
                    'INSERT INTO product_skin_attributes (product_id, attribute_id) VALUES (:pid, :aid)',
                    ['pid' => $productId, 'aid' => $id]
                );
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
