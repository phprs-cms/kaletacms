<?php
/** The "Firma" (Company) tab: details for the site (the Company details element) and for search engines (schema.org Organization / LocalBusiness). */
use Kaleta\Front\Company;

?>
<p class="smltxt"><?= e(t('The site shows these in the footer and on the contact page, and passes them to Google, maps and AI assistants.')) ?></p>
<?php // 4.2.0: what changes most comes first – the hours and the closed days; the registered details last ?>
<nav class="navigace-radek" aria-label="<?= e(t('On this page')) ?>">
	<a class="navigace" href="#opening-hours"><?= e(t('Opening hours')) ?></a>
	<a class="navigace" href="#closed-days"><?= e(t('Closed days')) ?></a>
	<a class="navigace" href="#address"><?= e(t('Address and contact')) ?></a>
	<a class="navigace" href="#company"><?= e(t('Company')) ?></a>
</nav>
<fieldset id="opening-hours" tabindex="-1">
<legend><?= e(t('Opening hours')) ?></legend>
<?php if (!Kaleta\Core\Hours::understood($app->settings())): // 4.0.2: the site language changed, the day names did not ?>
<p class="hlaska hlaska-varovani" id="hours-not-understood"><?= e(t(Kaleta\Core\Hours::NOT_UNDERSTOOD)) ?></p>
<?php endif ?>
<?php
$field('company_hours', 'Regular week', 'radky', 'One day or range of days per line: “Mo–Fr 8:00–17:00”, “Sa 9–12”, “Su closed”, lunch break “Tu 8–12, 13–17”. Empty = no opening hours.', 'rows="5" spellcheck="false"');
?>
</fieldset>
<fieldset id="closed-days" tabindex="-1">
<legend><?= e(t('Closed days and changed hours')) ?></legend>
<p class="smltxt"><?= e(t('Holidays, a closed day, shorter hours. The site shows them under the opening hours, knows whether it is open now, and shows a notice bar a few days ahead until the exception ends.')) ?></p>
<?php if ($hoursExceptions !== []): ?>
<div class="tab-obal"><table class="vypis"><tbody>
<?php foreach ($hoursExceptions as $ex): ?>
	<tr><td><?= e(Kaleta\Core\Hours::describe($ex)) ?></td><td class="smltxt"><?= $ex['notice_days'] > 0 ? e(t('notice %d days ahead', $ex['notice_days'])) : e(t('no notice')) ?></td>
		<td class="akce"><a class="navigace" href="<?= e($module->url('hours_sign', ['exception' => $ex['id']])) ?>" target="_blank" rel="noopener"><?= e(t('Door sign')) ?></a>
			<button class="navigace nebezpecne" type="submit" formaction="<?= e($module->url('hours_delete')) ?>" name="exception" value="<?= (int) $ex['id'] ?>" data-confirm-unsaved="<?= e(t('You have changes on this page that are not saved yet. Continue without them?')) ?>"><?= e(t('Delete')) ?></button></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php elseif ($hoursProposed === []): ?>
<p class="smltxt"><?= e(t('No closed days planned.')) ?></p>
<?php endif ?>
<?= $app->view->render('admin/hours_proposed', ['proposed' => $hoursProposed, 'applyUrl' => $module->url('hours_apply'), 'discardUrl' => $module->url('hours_discard')]) ?>
<?php
$typedDay = $app->session->get('hours_exception_draft'); // 4.2.0: a refused closed day comes back as it was typed, once
$typedDay = (is_array($typedDay) ? $typedDay : []) + ['from' => '', 'to' => '', 'closed' => true, 'hours' => '', 'note' => '', 'notice_days' => 7];
$app->session->remove('hours_exception_draft');
?>
<div class="radek"><label for="exception_from"><?= e(t('First day')) ?></label><div><input class="textpole" type="date" id="exception_from" name="exception_from" value="<?= e($typedDay['from']) ?>"></div></div>
<div class="radek"><label for="exception_to"><?= e(t('Last day (optional)')) ?></label><div><input class="textpole" type="date" id="exception_to" name="exception_to" value="<?= e($typedDay['to']) ?>"></div></div>
<div class="radek"><span class="popisek"></span><div class="volby"><label><input type="checkbox" name="exception_closed" value="1"<?= $typedDay['closed'] ? ' checked' : '' ?>> <?= e(t('Closed all day')) ?></label>
<span class="napoveda"><?= e(t('Untick it when you are open at different times.')) ?></span></div></div>
<div class="radek" data-aktivni-kdyz="exception_closed="><label for="exception_hours"><?= e(t('Open instead')) ?></label><div><input class="textpole" id="exception_hours" name="exception_hours" value="<?= e($typedDay['hours']) ?>" maxlength="100" placeholder="9:00–12:00">
<span class="napoveda"><?= e(t('More times with a comma: 9:00–12:00, 13:00–15:00.')) ?></span></div></div>
<div class="radek"><label for="exception_note"><?= e(t('Reason shown to visitors')) ?></label><div><input class="textpole siroke" id="exception_note" name="exception_note" value="<?= e($typedDay['note']) ?>" maxlength="150" placeholder="<?= e(t('e.g. Christmas')) ?>"></div></div>
<div class="radek"><label for="exception_notice"><?= e(t('Announce on the site')) ?></label><div><input class="textpole" type="number" min="0" max="60" id="exception_notice" name="exception_notice" value="<?= (int) $typedDay['notice_days'] ?>"> <?= e(t('days ahead')) ?>
<span class="napoveda"><?= e(t('0 = no notice bar.')) ?></span></div></div>
<div class="radek"><span class="popisek"></span><div><button class="navigace" type="submit" formaction="<?= e($module->url('hours_add')) ?>"><?= e(t('Add closed day')) ?></button>
<span class="napoveda"><?= e(t('Added right away; the other changes on this page are saved with it.')) ?></span></div></div>
</fieldset>
<fieldset id="address" tabindex="-1">
<legend><?= e(t('Address and contact')) ?></legend>
<?php
$field('company_street', 'Street and number', 'text', '', 'maxlength="200" autocomplete="street-address"');
$field('company_postcode', 'Postcode', 'text', '', 'maxlength="10" autocomplete="postal-code"');
$field('company_city', 'City', 'text', '', 'maxlength="120" autocomplete="address-level2"');
$field('company_country', 'Country (code)', 'text', 'Two-letter code, e.g. GB, IE, DE, FR. Empty = not stated.', 'maxlength="2" size="3"');
$field('company_phone', 'Phone', 'text', 'With the country code, e.g. +44 20 7946 0958.', 'maxlength="30" autocomplete="tel"');
$field('company_email', 'Public email', 'email', 'Contact for visitors and search engines. The site email from the General tab (where enquiries are sent) is not shown on the site.', 'maxlength="190" autocomplete="email"');
$field('company_map', 'Map link', 'url', 'Link to the place on Google Maps, OpenStreetMap or another map – the Business details element turns it into a “Show on map” link.');
$field('company_gps', 'Coordinates (optional)', 'text', 'Latitude and longitude, e.g. 50.0875, 14.4213 – a more precise location for maps and search engines.', 'maxlength="40"');
?>
</fieldset>
<fieldset id="company" tabindex="-1">
<legend><?= e(t('Company')) ?></legend>
<?php
$field('company_name', 'Registered company name', 'text', 'The exact registered name, e.g. “Novak Joinery Ltd”. Elsewhere the site uses the site name.', 'maxlength="200"');
?>
<div class="radek">
	<label for="company_type"><?= e(t('Business type')) ?></label>
	<div><select id="company_type" name="company_type">
<?php foreach (Company::TYPES as $type => $description): ?>
		<option value="<?= e($type) ?>"<?= $values['company_type'] === $type ? ' selected' : '' ?>><?= e(t($description)) ?></option>
<?php endforeach ?>
	</select>
	<span class="napoveda"><?= e(t('Search engines show opening hours, a map and reviews depending on the type. If customers visit you, do not choose “company without premises”.')) ?></span></div>
</div>
<?php
// the legal identifiers stay with administrators (3.2: editors may change the rest of Business details)
if ($app->auth()->isAdmin()) {
    $field('company_id', 'Company ID', 'text', 'Company identification number; in other countries its registration number.', 'maxlength="24"');
    $field('company_vat_id', 'VAT ID', 'text', 'VAT payers only, with the country prefix, e.g. DE123456789 or FR12345678901.', 'maxlength="14"');
    $field('company_register', 'Commercial register', 'text', 'Register court and entry, e.g. “Amtsgericht München, HRB 12345” or “Companies House, 01234567”. For the imprint.', 'maxlength="200"');
    $field('company_representative', 'Represented by', 'text', 'Who represents the company, e.g. “Managing director: Jane Smith” (Geschäftsführer). For the imprint.', 'maxlength="200"');
}
?>
</fieldset>
<?php if ($app->auth()->isAdmin()): // 3.50 N135: the template signs every colleague's replies – administrators only ?>
<fieldset id="signature" tabindex="-1">
<legend><?= e(t('E-mail signature')) ?></legend>
<?php
// 3.37: the fallback signature of whoever has no record in the Team collection (Builder\UserSignature)
$field('email_signature_template', 'Signature of people without a Team record', 'radky', 'For colleagues who have no record in the Team collection: one line of the signature per line, with {name} {position} {phone} {email} {company} {website} {address}. A line whose placeholders are all empty is left out. Empty = the standard layout with the photo and the logo. Each person copies it in My account → My e-mail signature and replies from Kaleta carry it.', 'spellcheck="false" maxlength="2400" placeholder="{name}&#10;{position}&#10;{phone} · {email}&#10;{company} · {website}"');
?>
</fieldset>
<?php endif ?>
