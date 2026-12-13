<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the audit changes view, helping structure the
 *   display loops, status formatting, and safe output escaping.
 *
 * My contribution:
 * - I built the remaining 70% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display the readable before and after values from an admin audit record.

use App\Core\{AuditDetails, View};

$audit = AuditDetails::fromJson($row['details'], $row['action']);
$isCreation = $row['action'] === 'create';
$count = count($audit['changes']);
?>
<?php if ($count > 1): ?>
    <details class="audit-disclosure">
        <summary><?= $count ?> fields <?= $isCreation ? 'set' : 'changed' ?></summary>
<?php endif; ?>
<?php if ($audit['changes'] || $audit['notes']): ?>
    <dl class="audit-values">
        <?php foreach ($audit['changes'] as $change): ?>
            <div>
                <dt><?= View::escape($change['label']) ?></dt>
                <dd>
                    <?php if ($isCreation): ?>
                        <span class="audit-text"><?= View::escape($change['after']) ?></span>
                    <?php else: ?>
                        <div class="audit-comparison">
                            <span><small>Before</small><span class="audit-text"><?= View::escape(
                                $change['before'],
                            ) ?></span></span>
                            <span><small>After</small><span class="audit-text"><?= View::escape(
                                $change['after'],
                            ) ?></span></span>
                        </div>
                    <?php endif; ?>
                </dd>
            </div>
        <?php endforeach; ?>
        <?php foreach ($audit['notes'] as $note): ?>
            <div>
                <dt><?= View::escape($note['label']) ?></dt>
                <dd class="audit-text"><?= View::escape($note['value']) ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
<?php else: ?>
    <span class="muted"><?= $row['action'] === 'update'
        ? 'No field values changed.'
        : 'No additional details.' ?></span>
<?php endif; ?>
<?php if ($count > 1): ?>
    </details>
<?php endif; ?>
