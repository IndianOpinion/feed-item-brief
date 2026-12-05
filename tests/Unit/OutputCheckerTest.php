<?php

declare(strict_types=1);

namespace IndianOpinion\FeedItemBrief\Tests\Unit;

use IndianOpinion\FeedItemBrief\Meta;
use IndianOpinion\FeedItemBrief\OutputChecker;
use IndianOpinion\FeedItemBrief\ReviewPanel;
use IndianOpinion\FeedItemBrief\Status;
use IndianOpinion\FeedItemBrief\Tests\Support\FakeModel;
use IndianOpinion\FeedItemBrief\Tests\Support\TestCase;

final class OutputCheckerTest extends TestCase
{
    private const SOURCE = "The mayor said: \u{201C}We will open the bridge by spring next year.\u{201D} The project cost 1,200,000 dollars and two hundred workers joined. Officials said the plan was approved yesterday.";

    /**
     * @param list<string> $paragraphs
     * @return \IndianOpinion\FeedItemBrief\CheckResult
     */
    private function check(array $paragraphs, ?string $language = 'en', int $max = 170)
    {
        return (new OutputChecker())->check(FakeModel::answer($paragraphs), self::SOURCE, 'Bridge to open in spring', $language, $max);
    }

    /** Test 26 (case 30, 41). */
    public function testRelativeTimeWordsAreFlaggedNotRejected(): void
    {
        $result = $this->check(['Officials approved the plan today, and the mayor spoke about the bridge.']);
        self::assertTrue($result->passed());
        self::assertSame(['relative_time: today'], $result->flags);

        $inSource = $this->check(['Officials said the plan was approved yesterday.']);
        self::assertSame([], $inSource->flags);
    }

    public function testRelativeTimeFlagReachesTheReviewPanel(): void
    {
        $this->plugin->intake->submit($this->item(), 'core-feed');
        $this->model->queue(FakeModel::answer(['The council met yesterday and approved the plan for the river bridge after a long debate.']));
        $this->plugin->processor->run();
        $record = $this->record(1);

        self::assertSame(Status::DRAFTED, $record->status);
        self::assertSame(['relative_time: yesterday'], ReviewPanel::data((int) $record->postId)['relative_time']);
    }

    /** Test 37 (case 41). */
    public function testInventedQuoteFailsAndARealOnePasses(): void
    {
        $invented = $this->check(["The mayor said \u{201C}we have no money for the bridge\u{201D} at the meeting."]);
        self::assertFalse($invented->passed());
        self::assertStringStartsWith('unsupported_quote', $invented->failures[0]);

        $real = $this->check(['The mayor said "we will open the bridge by spring" and took questions.']);
        self::assertTrue($real->passed(), implode('; ', $real->failures));

        $short = $this->check(['The mayor called it "a fine bridge" and left.']);
        self::assertTrue($short->passed(), 'quotes under four words are not checked');
    }

    /** Test 38 (case 41). */
    public function testSingleSourcePhrasesFail(): void
    {
        $result = $this->check(['Reports differ on when the bridge will open.']);
        self::assertContains('single_source_phrase: reports differ', $result->failures);
        self::assertFalse($this->check(['According to reports, the bridge opens in spring.'])->passed());
    }

    /** Test 39 (case 41). */
    public function testNarrationLinesAreRemovedAndTheRestKept(): void
    {
        $result = (new OutputChecker())->check([
            'headline' => 'Headline: Bridge to open by spring next year',
            'summary' => ["The mayor said the bridge opens in spring.\nWord count: 112", "Note: the source does not say who pays.", "## Background\n- a bullet\nWorkers joined the project. [Note: check this]"],
            'language' => 'en',
            'insufficient' => false,
        ], self::SOURCE, 'Bridge', 'en', 170);

        self::assertTrue($result->passed(), implode('; ', $result->failures));
        self::assertSame('Bridge to open by spring next year', $result->headline);
        self::assertSame(['The mayor said the bridge opens in spring.', 'Workers joined the project.'], $result->paragraphs);
        self::assertSame(5, $result->removedLines);
    }

    public function testNumbersWithSeparatorsAndWords(): void
    {
        self::assertTrue($this->check(['The project cost 1.2 million dollars? No: it cost 1,200,000 dollars.'])->passed() === false, '1.2 alone is not in the source');
        self::assertTrue($this->check(['The project cost 1,200,000 dollars.'])->passed());
        self::assertTrue($this->check(['The project cost 1 200 000 dollars.'])->passed());
        self::assertTrue($this->check(['About 200 workers joined.'])->passed(), 'two hundred in words');
        self::assertTrue($this->check(['Two workers joined the 200 others.'])->passed());
        $bad = $this->check(['About 300 workers joined.']);
        self::assertSame(['unsupported_number: 300'], $bad->failures);
    }

    public function testNumberCheckPassesWithAFlagForLanguagesWithoutAList(): void
    {
        $answer = FakeModel::answer(['300 travailleurs ont rejoint le projet du pont.'], 'Le pont ouvrira au printemps prochain', 'fr');
        $result = (new OutputChecker())->check($answer, 'Deux cents travailleurs ont rejoint le projet.', 'Pont', 'fr', 170);
        self::assertTrue($result->passed(), implode('; ', $result->failures));
        self::assertContains('unverified_number: 300', $result->flags);
    }

    public function testDateNumbersAreSupported(): void
    {
        $result = (new OutputChecker())->check(FakeModel::answer(['On 14 November 2026 the mayor spoke about the bridge.']), self::SOURCE, 'Bridge', 'en', 170, (new \DateTimeImmutable('2026-11-14T09:00:00Z'))->getTimestamp());
        self::assertTrue($result->passed(), implode('; ', $result->failures));
    }

    public function testNumberWordsFilterAddsALanguage(): void
    {
        add_filter('feed_item_brief_number_words', static function (array $lists): array {
            $lists['fr'] = ['units' => ['deux' => 2, 'trois' => 3], 'scales' => ['cent' => 100]];

            return $lists;
        });
        $result = (new OutputChecker())->check(FakeModel::answer(['Le conseil a vu 300 personnes au pont.'], 'Le conseil approuve le pont de la ville', 'fr'), 'Trois cent personnes sont venues au pont.', 'Pont', 'fr', 170);
        self::assertTrue($result->passed(), implode('; ', $result->failures));
        $bad = (new OutputChecker())->check(FakeModel::answer(['Le conseil a vu 400 personnes au pont.'], 'Le conseil approuve le pont de la ville', 'fr'), 'Trois cent personnes sont venues au pont.', 'Pont', 'fr', 170);
        self::assertSame(['unsupported_number: 400'], $bad->failures);
    }

    /**
     * Digits glued after letters belong to a name; the rest are numbers.
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function numberTokenCases(): array
    {
        return [
            'name with glued digits' => ['The iPhone16 launched.', []],
            'chipset and console names' => ['The M8 chip and the PS5.', []],
            'virus and summit names' => ['After COVID19 the G20 met on H5N1.', []],
            'digits inside a word' => ['Flight AI2025 and the B2B unit.', []],
            'name then a real number' => ['iPhone16 sold 300 units.', ['300']],
            'currency code Rs' => ['It costs Rs500 now.', ['500']],
            'currency code INR' => ['It costs INR500 now.', ['500']],
            'currency code in lower case' => ['It costs usd20 now.', ['20']],
            'currency code with separators' => ['A fine of Rs1,200 was paid.', ['1,200']],
            'rupee symbol' => ["It costs \u{20B9}500 now.", ['500']],
            'dollar symbol' => ['It costs $5 now.', ['5']],
            'unit suffix km' => ['A 10km road.', ['10']],
            'unit suffix G' => ['The 5G network.', ['5']],
            'ordinal suffix' => ['The 2nd round.', ['2']],
            'dimensions' => ['A 10x20 room.', ['10', '20']],
            'hyphen before the digits' => ['The COVID-19 rules.', ['19']],
            'space thousands' => ['It cost 1 200 000 dollars.', ['1 200 000']],
            'native digits after a space' => ["\u{0915}\u{0941}\u{0932} \u{0967}\u{0968}\u{0966}\u{0966}", ["\u{0967}\u{0968}\u{0966}\u{0966}"]],
            'native digits glued to a native word' => ["\u{0915}\u{094B}\u{0935}\u{093F}\u{0921}\u{0967}\u{0969}", []],
            // A figure after a name that ends in digits is its own number.
            'name, space, figure' => ['COVID19 100 new cases were reported.', ['100']],
            'model, space, capacity' => ['The iPhone16 256 GB model costs more.', ['256']],
            'model with a letter, space, capacity' => ['Galaxy S24 512 GB', ['512']],
            'name, thin space, figure' => ["COVID19\u{2009}100 new cases", ['100']],
            'name, comma, figure with a unit' => ['iPhone16,256GB', ['256']],
            // The whole glued run is the name: no tail after a dot or comma.
            'glued decimal' => ['Delhi PM2.5 levels hit 400 today', ['400']],
            'glued group' => ['G20,000 delegates', []],
            // Currency short forms glued to an amount.
            'Devanagari rupee short form' => ["\u{0930}\u{0941}500 \u{091C}\u{0941}\u{0930}\u{094D}\u{092E}\u{093E}\u{0928}\u{093E}", ['500']],
            'Devanagari rupee short form, long vowel' => ["\u{0930}\u{0942}500", ['500']],
            'taka and rupiah' => ['Tk500 and Rp5000', ['500', '5000']],
            // Fiscal and calendar periods: the digits are numbers.
            'fiscal year FY24' => ['FY24 profit', ['24']],
            'fiscal year FY2025' => ['FY2025 results', ['2025']],
            'quarter Q3' => ['Q3 results', ['3']],
            'half year H1' => ['H1 revenue', ['1']],
            'calendar year CY25' => ['CY25 outlook', ['25']],
            'quarter and fiscal year glued' => ['Q3FY25 results', ['3', '25']],
            'fiscal year range' => ['FY24-25 budget', ['24', '25']],
            'period prefixes are upper case only' => ['fy24 profit', []],
            'Q takes 1 to 4 only' => ['Audi Q7 launch', []],
            'a letter after the digits makes a name' => ['H1B visa', []],
            'three digits after FY' => ['FY245 code', []],
            'period prefix inside a longer word' => ['XFY24 code', []],
            'decimal after a period prefix' => ['Q3.5 build', []],
            // QA review inputs.
            'version number' => ['v2.0 released', []],
            'two amounts in a comma list' => ['Rs500,Rs600', ['500', '600']],
            // Scripts written without spaces: a digit next to a character is a figure.
            'Chinese count' => ['共有100人死亡', ['100']],
            'Japanese date' => ['2026年12月5日', ['2026', '12', '5']],
            'Japanese weight' => ['重さ1.5kg', ['1.5']],
            'Korean count' => ['총100명', ['100']],
            'Thai price' => ['ราคา500บาท', ['500']],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('numberTokenCases')]
    public function testNumberTokens(string $text, array $expected): void
    {
        self::assertSame($expected, OutputChecker::numberTokens($text));
    }

    public function testGluedDigitsInTheSourceStillSupportTheSummary(): void
    {
        self::assertSame(['16'], OutputChecker::numberTokens('The iPhone16 launched.', true));
        $answer = FakeModel::answer(['The iPhone 16 went on sale across the country this week.'], 'Phone goes on sale across the country', 'en');
        $result = (new OutputChecker())->check($answer, 'Shops began selling the iPhone16 this week across the country.', 'Phone', 'en', 170);
        self::assertTrue($result->passed(), implode('; ', $result->failures));
    }

    public function testFigureAfterANameWithDigitsIsStillChecked(): void
    {
        // Review: "COVID19 100" was one token and the summary side dropped it, figure and all.
        $answer = FakeModel::answer(['COVID19 100 new cases were reported in the city on Monday.'], 'New cases reported in the city', 'en');
        $result = (new OutputChecker())->check($answer, 'Health officials reported 80 new COVID19 cases in the city on Monday.', 'Cases', 'en', 170);
        self::assertContains('unsupported_number: 100', $result->failures);
        // And the source side keeps "19" and "100" apart, so 100 is supported when the source has it.
        self::assertSame(['19', '100'], OutputChecker::numberTokens('COVID19 100 new cases', true));
    }

    public function testWrongFiscalYearIsAnUnsupportedNumber(): void
    {
        // QA review: "FY25 profit" passed against a source that says FY24.
        $source = 'The company reported its FY24 profit on Monday, the filing said.';
        $wrong = (new OutputChecker())->check(FakeModel::answer(['The company reported its FY25 profit on Monday.'], 'Company reports its annual profit', 'en'), $source, 'Profit', 'en', 170);
        self::assertContains('unsupported_number: 25', $wrong->failures);
        $right = (new OutputChecker())->check(FakeModel::answer(['The company reported its FY24 profit on Monday.'], 'Company reports its annual profit', 'en'), $source, 'Profit', 'en', 170);
        self::assertTrue($right->passed(), implode('; ', $right->failures));
    }

    public function testLongRunWithoutDigitsIsFast(): void
    {
        // Review: the optional letter prefix was retried from every position, 4.5 s on 20,000 characters.
        $text = str_repeat('一', 20000) . ' 42';
        $start = microtime(true);
        self::assertSame(['42'], OutputChecker::numberTokens($text));
        self::assertLessThan(0.5, microtime(true) - $start);
    }

    public function testNameWithDigitsIsNotAnUnsupportedNumber(): void
    {
        $answer = FakeModel::answer(['The iPhone16 went on sale across the country this week.'], 'Phone goes on sale across the country', 'en');
        $result = (new OutputChecker())->check($answer, 'Shops began selling the new iPhone this week across the country.', 'Phone', 'en', 170);
        self::assertTrue($result->passed(), implode('; ', $result->failures));
        self::assertSame([], $result->flags);
    }

    public function testNativeDigitsNormalise(): void
    {
        self::assertSame('1200', OutputChecker::normaliseNumber("\u{0967}\u{0968}\u{0966}\u{0966}"));
        self::assertSame('1200', OutputChecker::normaliseNumber('1,200'));
        self::assertSame('100000', OutputChecker::normaliseNumber('1,00,000'));
        self::assertSame('3.5', OutputChecker::normaliseNumber('3,5'));
        self::assertSame('1200.5', OutputChecker::normaliseNumber('1.200,50'));
    }

    public function testOverLengthAndWrongLanguage(): void
    {
        $long = $this->check([trim(str_repeat('The mayor spoke. ', 40))], 'en', 60);
        self::assertSame(['over_length: 120 words, ceiling 66'], $long->failures);

        $wrong = $this->check(['The mayor spoke about the bridge.'], 'de');
        self::assertSame(['wrong_language: en, expected de'], $wrong->failures);
        self::assertTrue($this->check(['The mayor spoke about the bridge.'], null)->passed(), 'unknown item language skips the check');
    }

    public function testBadShapeIsAHardFailure(): void
    {
        $result = (new OutputChecker())->check(['headline' => 'A headline long enough', 'summary' => 'not a list', 'language' => 'en', 'insufficient' => false], 'x', 'y', 'en', 100);
        self::assertStringStartsWith('bad_shape', $result->failures[0]);
        $tooMany = (new OutputChecker())->check(FakeModel::answer(['a', 'b', 'c', 'd']), 'x', 'y', 'en', 100);
        self::assertStringStartsWith('bad_shape', $tooMany->failures[0]);
    }

    public function testLiteralEscapesInOutputAreDecodedBeforeChecks(): void
    {
        $result = $this->check(['The mayor’s bridge opens in spring.']);
        self::assertSame(["The mayor\u{2019}s bridge opens in spring."], $result->paragraphs);
    }

    /** Test 41 (case 43). */
    public function testRenderedLinkComesFromTheRecordNotTheModel(): void
    {
        $this->plugin->intake->submit($this->item(), 'core-feed');
        $this->model->queue(FakeModel::answer(['Rival Daily reported that the council met on Tuesday and approved the plan for the river bridge after a long debate.']));
        $this->plugin->processor->run();
        $postId = (int) $this->record(1)->postId;
        \WpStub::$currentPost = $postId;
        $html = apply_filters('the_content', \WpStub::$posts[$postId]->post_content);
        $this->plugin->frontend->hooks();
        $html = $this->plugin->frontend->ensureAttribution((string) $html);

        self::assertStringContainsString('<a href="https://news.example.org/2026/11/14/river-bridge" rel="nofollow noopener">Example News</a>', $html);
        self::assertSame('Example News', get_post_meta($postId, Meta::SOURCE_NAME, true));
    }
}
