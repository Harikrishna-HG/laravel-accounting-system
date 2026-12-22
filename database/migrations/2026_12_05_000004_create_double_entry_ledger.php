<?php

use App\Support\Database\RowGuards;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const POSTED = 'A posted journal entry cannot be changed or deleted; post a reversal instead';

    private const UNBALANCED = 'A journal entry must have at least two lines and its debits must equal its credits';

    private const LINE_AFTER_POST = 'Lines cannot be added to a journal entry after it is posted';

    private const ONE_SIDED = 'Each journal line must be either a positive debit or a positive credit';

    private const LINE_IMMUTABLE = 'Journal lines cannot be changed or deleted; post a reversal instead';

    /**
     * The chart of accounts the posting rules rely on. Seeded here, not in a
     * seeder, because posting cannot work without it in any environment.
     * [code, name, Nepali name, type, subtype, parent code, is_group]
     */
    private const ACCOUNTS = [
        ['1000', 'Assets', 'सम्पत्ति', 'asset', null, null, true],
        ['1110', 'Cash in hand', 'नगद मौज्दात', 'asset', 'cash', '1000', false],
        ['1120', 'Petty cash', 'सानो नगदी कोष', 'asset', 'cash', '1000', false],
        ['1130', 'Bank accounts', 'बैंक खाता', 'asset', 'bank', '1000', false],
        ['1140', 'Digital wallets (eSewa, Khalti)', 'डिजिटल वालेट (इसेवा, खल्ती)', 'asset', 'wallet', '1000', false],
        ['1150', 'Card and QR settlement', 'कार्ड तथा क्यूआर भुक्तानी समायोजन', 'asset', 'clearing', '1000', false],
        ['1200', 'Accounts receivable', 'आसामीबाट लिनुपर्ने', 'asset', 'receivable', '1000', false],
        ['1300', 'Inventory', 'मालसामान मौज्दात', 'asset', 'inventory', '1000', false],
        ['1310', 'Goods in transit', 'बाटोमा रहेको माल', 'asset', 'inventory', '1000', false],
        ['1400', 'VAT receivable (input VAT)', 'मू.अ.कर प्राप्य (खरिद)', 'asset', 'vat_input', '1000', false],
        ['2000', 'Liabilities', 'दायित्व', 'liability', null, null, true],
        ['2100', 'Accounts payable', 'साहुलाई तिर्नुपर्ने', 'liability', 'payable', '2000', false],
        ['2200', 'VAT payable (output VAT)', 'मू.अ.कर तिर्नुपर्ने (बिक्री)', 'liability', 'vat_output', '2000', false],
        ['2210', 'TDS payable', 'अग्रिम कर कट्टी तिर्नुपर्ने', 'liability', null, '2000', false],
        ['2250', 'Other taxes and charges payable', 'अन्य कर तथा शुल्क तिर्नुपर्ने', 'liability', null, '2000', false],
        ['2300', 'Customer advances and store credit', 'ग्राहक अग्रिम तथा स्टोर क्रेडिट', 'liability', null, '2000', false],
        ['3000', 'Equity', 'स्वामित्व पूँजी', 'equity', null, null, true],
        ['3100', "Owner's capital", 'पूँजी', 'equity', null, '3000', false],
        ['3200', 'Drawings', 'निजी खर्च', 'equity', null, '3000', false],
        ['3300', 'Retained earnings', 'सञ्चित नाफा', 'equity', null, '3000', false],
        ['3900', 'Opening balance equity', 'सुरुवाती मौज्दात समायोजन', 'equity', null, '3000', false],
        ['4000', 'Revenue', 'आम्दानी', 'revenue', null, null, true],
        ['4100', 'Sales', 'बिक्री', 'revenue', 'sales', '4000', false],
        ['4110', 'Sales returns', 'बिक्री फिर्ता', 'revenue', 'sales_returns', '4000', false],
        ['4200', 'Other income', 'अन्य आम्दानी', 'revenue', null, '4000', false],
        ['4210', 'Rounding off', 'पूर्णाङ्क समायोजन', 'revenue', null, '4000', false],
        ['5000', 'Cost of sales', 'बिक्री लागत', 'expense', null, null, true],
        ['5100', 'Cost of goods sold', 'बिक्री गरिएको मालको लागत', 'expense', 'cogs', '5000', false],
        ['5200', 'Inventory shrinkage and damage', 'मौज्दात नोक्सानी तथा क्षति', 'expense', null, '5000', false],
        ['6000', 'Operating expenses', 'सञ्चालन खर्च', 'expense', null, null, true],
        ['6110', 'Office supplies', 'कार्यालय सामग्री', 'expense', null, '6000', false],
        ['6120', 'Utilities', 'बिजुली, पानी तथा इन्टरनेट', 'expense', null, '6000', false],
        ['6130', 'Rent', 'घर भाडा', 'expense', null, '6000', false],
        ['6140', 'Salaries and wages', 'तलब तथा ज्याला', 'expense', null, '6000', false],
        ['6150', 'Transport', 'ढुवानी', 'expense', null, '6000', false],
        ['6160', 'Marketing', 'विज्ञापन तथा बजारीकरण', 'expense', null, '6000', false],
        ['6170', 'Repairs and maintenance', 'मर्मत सम्भार', 'expense', null, '6000', false],
        ['6180', 'Staff refreshments', 'खाजा तथा कर्मचारी कल्याण', 'expense', null, '6000', false],
        ['6190', 'Miscellaneous expenses', 'विविध खर्च', 'expense', null, '6000', false],
        ['6200', 'Bank charges', 'बैंक शुल्क', 'expense', null, '6000', false],
        ['6210', 'Card and wallet fees', 'कार्ड तथा वालेट शुल्क', 'expense', null, '6000', false],
    ];

    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name');
            $table->string('name_ne')->nullable();
            $table->string('type', 10);           // asset, liability, equity, revenue, expense
            $table->string('subtype', 20)->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->boolean('is_group')->default(false);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('type');
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_number', 30);
            $table->foreignId('fiscal_year_id')->constrained()->restrictOnDelete();
            $table->string('voucher_type', 20);   // sales, credit_note, receipt, payment, expense, journal, reversal
            $table->date('entry_date');
            $table->char('period_bs', 7);         // 2083-08
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('narration', 500);
            // Unique: an entry can be reversed once at most.
            $table->foreignId('reversal_of')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->unsignedBigInteger('posted_by')->nullable()->index();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->unique(['fiscal_year_id', 'voucher_number']);
            $table->index(['source_type', 'source_id']);
            $table->index('entry_date');
            $table->index('period_bs');
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            // The customer or supplier a receivable or payable line belongs to,
            // which makes the control accounts double as sub-ledgers.
            $table->string('party_type')->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('memo')->nullable();
            $table->timestamps();

            $table->index('account_id');
            $table->index(['party_type', 'party_id']);
        });

        $this->seedAccounts();
        $this->createGuards();
    }

    public function down(): void
    {
        $this->dropGuards();

        // Accounts reference their parent group, and SQLite checks that even when
        // the whole table is dropped.
        Schema::withoutForeignKeyConstraints(function () {
            Schema::dropIfExists('journal_lines');
            Schema::dropIfExists('journal_entries');
            Schema::dropIfExists('accounts');
        });
    }

    private function seedAccounts(): void
    {
        $ids = [];
        $now = now();

        foreach (self::ACCOUNTS as [$code, $name, $nameNe, $type, $subtype, $parent, $isGroup]) {
            $ids[$code] = DB::table('accounts')->insertGetId([
                'code' => $code,
                'name' => $name,
                'name_ne' => $nameNe,
                'type' => $type,
                'subtype' => $subtype,
                'parent_id' => $parent ? $ids[$parent] : null,
                'is_group' => $isGroup,
                'is_system' => true,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function createGuards(): void
    {
        $posted = $this->quote(self::POSTED);
        $unbalanced = $this->quote(self::UNBALANCED);
        $lineAfterPost = $this->quote(self::LINE_AFTER_POST);
        $oneSided = $this->quote(self::ONE_SIDED);

        $sums = 'FROM journal_lines WHERE journal_entry_id = NEW.id';
        $badSides = 'NEW.debit < 0 OR NEW.credit < 0 OR (NEW.debit > 0 AND NEW.credit > 0) OR (NEW.debit = 0 AND NEW.credit = 0)';
        $parentPosted = '(SELECT posted_at FROM journal_entries WHERE id = NEW.journal_entry_id) IS NOT NULL';

        switch (DB::connection()->getDriverName()) {
            case 'sqlite':
                DB::unprepared("CREATE TRIGGER journal_entries_posted_immutable BEFORE UPDATE ON journal_entries
                    WHEN OLD.posted_at IS NOT NULL BEGIN SELECT RAISE(ABORT, {$posted}); END");
                DB::unprepared("CREATE TRIGGER journal_entries_balanced BEFORE UPDATE OF posted_at ON journal_entries
                    WHEN NEW.posted_at IS NOT NULL AND (
                        (SELECT COUNT(*) {$sums}) < 2
                        OR (SELECT ROUND(COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0), 2) {$sums}) <> 0
                        OR (SELECT COALESCE(SUM(debit), 0) {$sums}) <= 0)
                    BEGIN SELECT RAISE(ABORT, {$unbalanced}); END");
                DB::unprepared("CREATE TRIGGER journal_entries_posted_no_delete BEFORE DELETE ON journal_entries
                    WHEN OLD.posted_at IS NOT NULL BEGIN SELECT RAISE(ABORT, {$posted}); END");
                DB::unprepared("CREATE TRIGGER journal_lines_parent_unposted BEFORE INSERT ON journal_lines
                    WHEN {$parentPosted} BEGIN SELECT RAISE(ABORT, {$lineAfterPost}); END");
                DB::unprepared("CREATE TRIGGER journal_lines_one_sided BEFORE INSERT ON journal_lines
                    WHEN {$badSides} BEGIN SELECT RAISE(ABORT, {$oneSided}); END");
                RowGuards::forbidUpdate('journal_lines', 'journal_lines_immutable', self::LINE_IMMUTABLE);
                RowGuards::forbidDelete('journal_lines', 'journal_lines_no_delete', self::LINE_IMMUTABLE);
                break;

            case 'mysql':
            case 'mariadb':
                DB::unprepared("CREATE TRIGGER journal_entries_guard_update BEFORE UPDATE ON journal_entries FOR EACH ROW
                    BEGIN
                        IF OLD.posted_at IS NOT NULL THEN
                            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = {$posted};
                        END IF;
                        IF NEW.posted_at IS NOT NULL AND (
                            (SELECT COUNT(*) {$sums}) < 2
                            OR (SELECT COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) {$sums}) <> 0
                            OR (SELECT COALESCE(SUM(debit), 0) {$sums}) <= 0) THEN
                            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = {$unbalanced};
                        END IF;
                    END");
                DB::unprepared("CREATE TRIGGER journal_entries_guard_delete BEFORE DELETE ON journal_entries FOR EACH ROW
                    BEGIN
                        IF OLD.posted_at IS NOT NULL THEN
                            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = {$posted};
                        END IF;
                    END");
                DB::unprepared("CREATE TRIGGER journal_lines_guard_insert BEFORE INSERT ON journal_lines FOR EACH ROW
                    BEGIN
                        IF {$parentPosted} THEN
                            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = {$lineAfterPost};
                        END IF;
                        IF {$badSides} THEN
                            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = {$oneSided};
                        END IF;
                    END");
                RowGuards::forbidUpdate('journal_lines', 'journal_lines_immutable', self::LINE_IMMUTABLE);
                RowGuards::forbidDelete('journal_lines', 'journal_lines_no_delete', self::LINE_IMMUTABLE);
                break;

            case 'pgsql':
                $lineImmutable = $this->quote(self::LINE_IMMUTABLE);
                DB::unprepared("CREATE OR REPLACE FUNCTION journal_entries_guard_fn() RETURNS trigger AS \$\$
                    DECLARE n integer; dr numeric; cr numeric;
                    BEGIN
                        IF OLD.posted_at IS NOT NULL THEN
                            RAISE EXCEPTION {$posted};
                        END IF;
                        IF TG_OP = 'DELETE' THEN
                            RETURN OLD;
                        END IF;
                        IF NEW.posted_at IS NOT NULL THEN
                            SELECT COUNT(*), COALESCE(SUM(debit), 0), COALESCE(SUM(credit), 0) INTO n, dr, cr {$sums};
                            IF n < 2 OR dr <> cr OR dr <= 0 THEN
                                RAISE EXCEPTION {$unbalanced};
                            END IF;
                        END IF;
                        RETURN NEW;
                    END \$\$ LANGUAGE plpgsql");
                DB::unprepared('CREATE TRIGGER journal_entries_guard BEFORE UPDATE OR DELETE ON journal_entries
                    FOR EACH ROW EXECUTE FUNCTION journal_entries_guard_fn()');
                DB::unprepared("CREATE OR REPLACE FUNCTION journal_lines_guard_fn() RETURNS trigger AS \$\$
                    BEGIN
                        IF TG_OP <> 'INSERT' THEN
                            RAISE EXCEPTION {$lineImmutable};
                        END IF;
                        IF {$parentPosted} THEN
                            RAISE EXCEPTION {$lineAfterPost};
                        END IF;
                        IF {$badSides} THEN
                            RAISE EXCEPTION {$oneSided};
                        END IF;
                        RETURN NEW;
                    END \$\$ LANGUAGE plpgsql");
                DB::unprepared('CREATE TRIGGER journal_lines_guard BEFORE INSERT OR UPDATE OR DELETE ON journal_lines
                    FOR EACH ROW EXECUTE FUNCTION journal_lines_guard_fn()');
                break;

            default:
                throw new LogicException('The ledger guards are not implemented for this database driver.');
        }
    }

    private function dropGuards(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS journal_lines_guard ON journal_lines');
            DB::unprepared('DROP TRIGGER IF EXISTS journal_entries_guard ON journal_entries');
            DB::unprepared('DROP FUNCTION IF EXISTS journal_lines_guard_fn()');
            DB::unprepared('DROP FUNCTION IF EXISTS journal_entries_guard_fn()');

            return;
        }

        foreach ([
            'journal_entries_posted_immutable', 'journal_entries_balanced', 'journal_entries_posted_no_delete',
            'journal_lines_parent_unposted', 'journal_lines_one_sided',
            'journal_entries_guard_update', 'journal_entries_guard_delete', 'journal_lines_guard_insert',
            'journal_lines_immutable', 'journal_lines_no_delete',
        ] as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        }
    }

    private function quote(string $message): string
    {
        return "'".str_replace("'", "''", $message)."'";
    }
};
