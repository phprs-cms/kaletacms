# Kaleta changelog

What each released version brought, newest first. Owner decisions that set the direction are kept where they were made
("Direction after …"). What comes next is in the [roadmap](ROADMAP.md); compatibility promises are in the
[release policy](RELEASE-POLICY.md). Entries are history: names of classes, tools and settings are the ones of that release.

## 4.7.0 – interviews in person or online, 24-hour times, old details found, a photo changed from the phone (30 December 2026)

Installs in one step from any earlier 4.x. No database change (still 149); the MCP tools are the same.

**Interviews**
- **Plan an interview starts with its type: In person or Online meeting.** In person asks for the address (ready from Business details), Online meeting
  for the link of the call, for example from Teams, Google Meet or Zoom. Only the field of the chosen type is shown, required and saved;
  switching between the two keeps what was typed. The type is said in words, with the link to open, on the application, in the calendar of
  interviews, in My work and above the e-mail to the applicant. An interview that has both an address and a link keeps both: only it
  offers a third type, *In person, with a link for joining online*.
- The date, the start and the length stand on one line, and the form says when the interview ends.

**Time**
- **The time of day is 24-hour everywhere in the administration.** Until now the field followed the browser and the region of the
  computer, so some people had to choose AM or PM. Type `14:30`, `14.30`, `1430`, `930` or `9`, or choose from a list of quarter hours, with
  the mouse, a finger or the keyboard. A time between the quarters, such as 09:10, stays exactly as it is.
- A click selects the time, so typing replaces it. The arrows write the next quarter hour into the field at once; Escape gives back the time
  from before.
- The builder takes a time as you type it. One it does not understand is named at its field, and nothing is saved or published until you
  correct it. Until then the page keeps the time from before: *Undo* shows it again, and a copy of the element or leaving the page works with it.
- The same field replaces the time of interviews, tasks, activities of a contact, bookings entered by hand, scheduled runs, the pre-order deadline
  and maintenance windows, and – next to the date – of news, pages, collection items, newsletters and the builder.

**Old details and sample texts**
- After a new phone, e-mail or address is saved in Business details, the screen says where the old one is still written in the
  texts of the website: pages, news, collection items, site parts, pop-ups and components, with a link to each place. Phone
  numbers are found however they are spaced, with or without the country code, and in phone and WhatsApp links too. When the
  field holds two numbers (577 123 456 / 602 111 222), only the one that is gone counts as old.
- "Ask Claude to correct it" opens a new request with the text filled in. Nothing is changed or sent by itself.
- A hidden page, a draft and a scheduled news item are listed with their state, for example *– draft*.
- The message shows once. Places in sections you cannot open are only counted, without their names.
- The Dashboard says how many published pages still have sample texts, for administrators and editors with Pages. The row leads to
  a list of those pages (Pages, tab "Sample texts"), where each page leads to "Texts of this page", also on a computer, with a sentence that says what to do. Until they are written over, "Everything is all right" does not show.

**Pages from the phone**
- "Texts of this page" shows the photos of the page at their place among the texts. Replace a photo from the camera, the gallery or Media and edit its
  description; the size, crop, link and caption stay as they are, and the photo goes to the draft like a text. Galleries, backgrounds
  and photos of components and collection lists still wait for a computer.
- A photo that cannot be used (not a picture, too large, HEIC) says so at its field, and nothing you typed is lost. A photo from a save that did not go through is not left in Media.
  When someone else removed the picture meanwhile, the form says that your photo has no place any more.
- The form names every sample text that is still on a page visitors can see, also a placeholder in square brackets in a button, a price table or a photo description, with links to the fields – whenever it is opened, and after "Save and publish". Publishing is never blocked.
- A new page on a phone starts as a simple text page. A ready-made layout is created there too and goes straight to its texts and photos,
  not to the builder, which needs a larger screen. On a computer nothing changes.
- **Restore it** on a new page also brings back what depends on the choices, such as the text of the button.

**News**
- **Save keeps a news item open, Save and close returns to the list** – the same bar, words and order as in the form of a page. Until now
  Save left the form and *Save and continue* stayed. The bar is in view all the way down, also on a phone; *View on site* or *Preview*
  stands at the top of the form, as in Pages.
- After a news item that visitors can see is saved, the message says that it is on the site and has a link to it.
- One news item goes to the trash from its ⋯ menu in the list and from the bottom of its form, after a question that speaks of the site only when the item is on it. The message offers
  *Undo*, which brings back exactly this item, as a draft.
- Under the list there is one way to move the ticked items to the trash – *Move to trash* among the actions – and it asks first. The
  button *Delete selected*, which did not ask, is gone.

**Pages**
- The list fits a narrow window without scrolling sideways. *In navigation* leaves first, then the address and then
  when the page was edited. All of it is in the form of the page. A name of one long word breaks into two lines.
- After a page is moved to the trash, the message offers *Undo*. The page comes back hidden. The question before it says so too, and speaks of the site only when the page is on it.

**Change log**
- **Every row says in words where and what was done**, in all languages of the administration – also rows written by older versions, by
  actions that are gone and by Claude. The stored log is not changed. An action nobody named is shown without underscores.
- A row leads to its page, news item, collection item, pop-up, enquiry, customer… when the row itself or its technical entry holds the number of the record, the
  record still exists and you may open its section. *Versions* beside it opens the history where there is one (of a page in the builder).
- **One change by Claude is one row.** The technical entry of the tool opens in that row; the screen says how many entries are folded, and the
  count and the pages are of the rows you see. When it is not certain that two entries belong together, both stay.
- *Claude sessions* say what was done instead of the names of tools.
- The filter *Where* offers one name once, although older versions wrote it under another code.
- The whole row fits a tablet without scrolling the table sideways.

**Fixed**
- A time that Kaleta does not understand is refused with a message. It used to become 23:59 in the pre-order deadline, "any time" in a
  maintenance window, and *now* in the publish date of a news item.
- A news item that could not be saved comes back with the address, the original of a translation and *Mark as updated* as you left them. An empty
  address stays empty, so it is made from the corrected headline.
- A long address of a picture among the social posts of a news item no longer makes the page wider than a phone.
- Czech: the description of *Quotes and internal prices* in Features is translated; Facts no longer say twice, in two forms, that there are none; the
  length of a title and a description reads correctly for every number.

## 4.6.1 – what you typed stays, and the lists agree (24 December 2026)

A second look at the new administration: small things that lost a text, hid a button or looked different from one screen to the
next. Installs in one step from any earlier 4.x. No database change (still 149); the MCP tools are the same.

**Requests to Claude**
- When the changes were taken back, "Send to Claude again" now sends the reply you have just typed with the request, in one step.
- A request that Claude declined can be sent again or closed in the same way. Until now it stayed in the list for two weeks.
- "Waiting for you" and the menu put requests ready for review and Claude's questions above declined and taken back ones, and the
  Dashboard says under each what to do. Pages with unpublished changes are there by name only.
- "It is about" on a new request offers only pages, news and items you may open; a news author sees their own news.
- A request starts right under the top bar: the tabs of the Claude section stand over the list only, and the title is there once.

**Forms**
- Signed out in another tab: every form that watches for unsaved changes – an enquiry reply, a customer, a task, a page, a news item and others –
  now keeps what you typed and offers to sign in in a new tab, as a request to Claude already did.
- In an enquiry "Send reply" stands right under the text, in view on a usual computer screen. The subject, saved replies and attachments are below it.
- The bar of an enquiry beside its list takes one line less when it has many buttons.

**Lists, menu and phone**
- Rows in Pages are lower: the address takes one line (whole in its tooltip), and who made a draft
  stands under the date – Claude first, when it was Claude.
- News shows the number of items in every tab, as Pages does. The link to the public page is called View everywhere, and Filter is the same quiet button in every list.
- In a low window the menu shows three requests and tighter rows.
- The top bar says just "Claude connected"; the time of the last call is in its tooltip.
- Ask Claude, Menu and System status no longer scroll sideways on a small phone (320 px).

## 4.6.0 – Ask Claude where you work, enquiries beside their list (24 December 2026)

A request to Claude can start at the thing it is about, and an open enquiry keeps the list next to it. Installs in one step from any
earlier 4.x. No database change (still 149); the MCP tools are the same.

**Ask Claude**
- "Ask Claude" at every page, news item and collection item opens a new request that already says what it is about – beside the row's
  action (in Pages, on a phone and where there is less room its icon alone) or in its ⋯ menu.
- The quick search (Ctrl K, ⌘K) ends with "Ask Claude: …" and what you typed; it opens a new request with that text. Nothing is saved until
  you save it, and Enter chooses it only when nothing was found.
- A request needs no title; its first sentence is used.
- A request that could not be saved comes back as you typed it. Only attachments have to be chosen again.
- When you have been signed out meanwhile, what you typed for Claude stays on the page until you sign in again.

**Enquiries**
- In a window from about 1200 px an open enquiry has on its left the list you came from: the same tab, kind, search and order. A dot marks
  a new enquiry, and only clicking one opens it and marks it as read.
- An enquiry you have just answered or resolved stays open and in the list until you go on. Marking it as resolved no longer leads
  away to the list.
- On a usual laptop the handling, the customer, the deal and the tasks are now below the conversation; on a wide monitor they stay beside it. The bar at
  the top names the responsible person; click the name to get to the handling.
- Printing an enquiry gives what the visitor sent and the whole conversation with the texts of your replies and your internal notes, nothing
  else. The print is dark on white also from the dark mode, in the whole administration.

**Forms**
- The button for choosing a file looks like the other buttons.

## 4.5.0 – a calmer menu, one top bar and a Dashboard in one column (24 December 2026)

The administration opens with the request to Claude and with what waits for you. Installs in one step from any earlier 4.x. No database
change (still 149); the MCP tools are the same.

**Menu and top bar**
- The menu begins with the Dashboard, the search and "Ask Claude" with up to five requests – those that wait for you first, marked with
  a dot – and a button for a new one. The groups and their folding stay; the site, your account and signing out are always in view at the bottom.
- One bar stays at the top of every screen: the name of the screen on the left; the Claude connection, the notifications and the
  light/dark switch on the right. On a phone the connection is a dot and the menu is a panel from the left.
- A name too long for the bar stands whole at the top of the content.

**Dashboard**
- One column: "Ask Claude" first, the quick buttons under it, then one list "Waiting for you" instead of tiles and separate boxes.
- Under the box one quiet line says when Claude starts; the examples and the way without saving are one click away. A framed warning
  is there only when requests would wait.
- Requests ready for review or with a message from Claude stand in that list by name, the same ones as in the menu. Pre-orders for today
  and new whistleblowing reports are in it too.
- The first eight rows are open, the others one click away. When nothing waits, one line says so.
- Visits are one sentence about seven whole days with a link to Statistics; the latest enquiries and edits are short links.

**Behind it**
- A new request in which Claude has already written says so in the list, too. A question from Claude keeps waiting after its session was undone.
- The hint of a field that is switched off is readable in full contrast.
- Every screen has exactly one main heading for screen readers.

## 4.4.0 – a request to Claude is one screen (23 December 2026)

What Claude did for a request is now beside the conversation, with a preview, and can be published there. Installs in one step from any
earlier 4.x. No database change (still 149); the MCP tools are the same.

**The request**
- The conversation comes first, the changes stand under Claude's last message and the preview is beside them. A phone has two tabs.
- The list keeps two groups apart: what is on the website already, and drafts. Deleted and trashed content and new addresses come first.
- Every row shows the text before and after and says what publishing will do: it goes on the website, stays hidden or appears later.
- "Publish changes" publishes the ticked page layouts, news, collection items and proposed opening hours. A draft somebody has changed
  since you opened the request is left out and named. Other drafts, such as the header or the look, have a link to their own screen.
- When nothing from the request is left to publish, it is done by itself. "Mark as reviewed" is still there.
- A reply to a finished request returns it to Claude. Drafts from before the reply stay in the list and keep the request open.
- Administrators can take the whole Claude session back from the request. The question names what goes
  back, and apart from it what stays because somebody has published or edited it since.
- Each person sees only the changes of the sections they may open, and publishes only what they may publish.
- The states are said in words: waiting for Claude, Claude started on a date, Claude wrote to you, ready for review.

**Behind it**
- Publishing one page, news item, collection item or proposed opening hours is one shared step, also used by the bulk actions in Pages,
  News and Collections. Entries that are already published no longer get a new edit time there.

## 4.3.3 – the administration says how things really are (23 December 2026)

From any 4.x release it installs like any update, in one step. No migration (**database 149**); the minimum stays **PHP 8.3**. The MCP
tools are the same.

**Pages**

- Publishing several pages at once from the tab Unpublished changes now really publishes their changes. The message names the pages
  that went live and those that were left out, and says when the changed look of the site is still a draft.
- In the other tabs of Pages the action is called Show on the site. It only makes hidden pages visible and says when a page still has
  unpublished changes.

**Dashboard**

- Read enquiries that wait for your answer have their own row, which leads to a list of exactly these: nobody has replied, the customer
  has answered again, or your e-mail was not delivered. Those you answered from your own mail program can be marked as resolved there.
- On a phone and in narrower windows Ask Claude is always the first block, and the quick buttons follow it.

**Requests to Claude**

- After you send a request, the message and the request itself offer a button that copies one sentence about it and opens Claude. If a
  scheduled run picks requests up, the message says when.
- A request that Claude finished is shown as Ready for review. It becomes Done when a person confirms it with one button, which also
  ends the reminder on the dashboard.
- Undoing a Claude session keeps Claude's messages in the request. A request that was finished says who took the changes back and
  when, and waits until you send it to Claude again or close it.
- The result of an undo names the pages and other content that went back, and says what stayed because somebody changed it later.

## 4.3.2 – refused forms keep what you typed (23 December 2026)

From any 4.x release it installs like any update, in one step. No migration (**database 149**); the minimum stays **PHP 8.3**. The MCP
tools are the same; the counts of unpublished drafts they return are more accurate.

**Collections**

- When an item, a category or the settings of a collection cannot be saved, the form comes back with everything you typed and says
  what to correct.
- When an item is saved but a field had an invalid value, the message also shows what you had typed there.
- A collection with more than 100 items that share an order number has a new button, Number the items in this order. It gives them
  10, 20, 30… without changing the order on the site, and you can then arrange them by dragging.
- A new item from an import or from Claude that brings no order number goes to the end of a list you have put in order by hand, as
  one added in the form does. Lists sorted by name stay as they were.

**Dashboard**

- Opening a page or a site part in the builder and leaving without a change is no longer reported as unpublished changes on the
  dashboard, in the lists, in My work or in the monthly report. The only exception is the wrapper of a news article, which is always
  reported, because its template looks the same as a part that was only opened.

## 4.3.1 – enquiries at a glance and nothing lost (23 December 2026)

From any 4.x release it installs like any update, in one step. No migration (**database 149**); the minimum stays **PHP 8.3**. MCP is
unchanged.

**Enquiries**

- The list of enquiries shows each enquiry on one line with its message once, and everything else about it is in the ⋯ menu, where you can also mark it as resolved.
- The kind of enquiry is now a select next to the search, so the filters take one row.
- Resolved enquiries no longer have an orange warning stripe, and new ones stand out with a bold name.
- Enquiries > Mine lists the open enquiries first and the resolved ones after them.
- On a phone, a long column name in a list no longer runs out of its card, and the jobs in System status show the name beside the value instead of over it.

**Nothing typed is lost**

- Collection items filtered by a language can be put in order by dragging, just like the whole list.
- A new collection item goes to the end of a list you have put in order by hand; lists sorted by name stay as they were.
- A closed day that is already over, for example with last year's date, is refused with an explanation instead of being saved out of sight.
- Saving a page, a news category or a collection item while its language version is switched off no longer moves it to the main language.
- Add closed day on Business details also saves the other changes on the page, removing or applying a closed day asks first if something is not saved, and a page, news item or category that could not be saved warns you before you leave it.
- View and Preview of a news item open it in its own language, also when two languages share the same address.

**The public site**

- A card with a photo, a map, a video, a form or social network icons no longer disappears from the site when the opening hours are empty.
- robots.txt now closes only the search page itself, so pages such as /hledani-uniku-vody or /search-engine-optimisation can be crawled by search engines.
- A job page with only one salary figure shows it without a stray dash.
- Phone numbers and e-mails are links to call or write on the pages of people, unless you built the item template yourself, and on the
  pages of newly created branches collections. A number with an extension, opening hours or a second number stays plain text.
- The page of a branch describes itself in search results by its note and address instead of its opening hours.
- The breadcrumb data of collection items no longer contains a level without an address when the collection has no visible list page.
- A long e-mail or web address in a text breaks into lines instead of making the page scroll sideways on a small phone.

## 4.3.0 – easier everyday work (23 December 2026)

From any 4.x release it installs like any update, in one step. No migration (**database 149**); the minimum stays **PHP 8.3**. MCP is
unchanged.

1. **Items of a collection are put in order by dragging a handle** – with a mouse, or with a finger on a phone – or with the arrow keys,
   Home and End. Save order then stores the new order. Typing the numbers still works, and items on other pages, outside the filter or in
   another language keep their numbers.
2. **From page to page inside the builder:** Ctrl+K (⌘K) or a click on the page title finds another page and opens its builder. The draft
   is saved before you leave; if it cannot be saved, you stay on the page and are told why.
3. **See a layout before you choose it:** the ready-made layouts of a new page and the templates of the header, footer and other site
   parts have small live previews in the colours and fonts of your site. The templates page also shows the current part.
4. **The installer shows a picture of every starter site** and its whole home page. Moving a site and starting from an export are two
   short choices below.

## 4.2.2 – small repairs after the weekly visit (22 December 2026)

No migration (**database 149**); MCP is unchanged.

1. **Counts on the dashboard read right for every number:** "New enquiries: 1" instead of "1 New enquiries", in every language of the
   administration.
2. **The page where an applicant keeps or deletes their application, and the one where a customer refuses requests for a testimonial, have
   buttons in the look of the site.** Until now they were plain buttons of the browser. The choice the applicant opened from the e-mail leads.
3. **In the builder, an element added or duplicated below the visible part of the page comes into view.**
4. The button Use this template of a site part stands under its description, not behind its last word.

## 4.2.1 – requests to Claude first (22 December 2026)

A small release on top of 4.2.0. No migration (**database 149**); MCP is unchanged.

1. **Ask Claude is the first block of the dashboard again**, above what needs your attention – many people sign in only to write there
   what should change on the site. 4.2.0 had moved it below the visits.

## 4.2.0 – the weekly visit (22 December 2026)

The administration for people who open it once a week, and new sites that look finished from the first minute. From any 4.x release it
installs like any update, in one step. No migration (**database 149**); the minimum stays **PHP 8.3**. **MCP:** the same tools,
parameters and descriptions as 4.1.7, and the server instructions are unchanged; results only gain keys (`note`, `notes`, and English
names beside a few Czech ones: `usage`, `options`, `news`, `label`, `ratio`).

**The administration**

1. **The dashboard says what needs your attention** in one list – new enquiries and how long the oldest has waited, unpublished changes,
   news drafts, addresses not found, backups, updates, problems of System status – or in one line that everything is all right. Latest
   enquiries show who wrote and what they want; tiles appear only for what waits. The header leads to the texts of a page and to the
   opening hours.
2. **Connecting Claude no longer nags:** one card that an administrator can put away with Not now, and a calm mark in the header until
   Claude was connected for the first time. Red means that a connection which worked is gone.
3. **An enquiry puts the answer first:** the customer's first message is shown once, the reply is right below it, and the internal note is
   folded underneath. On a phone the subject, attachments and what happens after sending fold into one line.
4. **Pages, News and collection items show one line per record:** one visible action and the rest in a menu under the ⋯ button. About twice
   as many pages fit on a screen; on a phone the three lists have short cards.
5. **Long forms keep Save in reach:** the form of a page, the settings of a collection and Business details have a bar with Save at the
   bottom of the window. In a page and a collection, Save and Ctrl+S (⌘S on a Mac) stay in the form, and Save and close goes back.
6. **Business details start with what changes most:** the opening hours, then closed days, then the address. A closed day that is filled in
   but not added yet is saved with Save settings; a refused one comes back as you typed it.
7. The Edit form in the side panel of a deal or a customer has its fields in full width. A declined or accepted quote does not go back to
   sent while another version of it is sent or accepted.

**The public site**

8. **The link for editing in the corner of the site is readable on every design** and leads to the right place – a text page to its text, a
   built page to the builder, on a phone to the form with its texts. Signed-in editors also get it on lists of news and on collection
   items. The preview of what is not live says Hidden, Draft or Scheduled.
9. The newsletter confirm and unsubscribe pages use the button of the site. Whoever closes a pop-up window with Escape and goes on with Tab
   right away is no longer pulled back.

**New sites**

10. **A new site starts finished:** the footer links to the pages of the site, the Business starter has a full About us page, and the contact
    page has no heading with nothing below it.
11. **Also on existing sites:** in a grid of equal columns (or with a narrow first one) where visitors see only one item, the item takes the
    row at a reading width instead of standing beside an empty column. A heading such as "Contact details" is left out when none of
    the contact details below it is filled in; the builder still shows it. Numbers in the section Numbers on a light background fit
    their column at every width.

**Claude and imports**

12. A list where a tool expects a text is a readable error, tags may be a list, and a tool that fails says so instead of an HTML error page. `edit_build` with
    publish does not publish a batch in which an operation failed; `save_menu` says which items visitors will not see; undoing a session
    no longer takes the site's own stamps for somebody's later change.
13. A news category can be created in or moved to a language version, and a news item is refused instead of landing in another language
    than asked.
14. HTML to build: the children of a grid or flex stay its items. A class keeps its background image when a colour with commas stands
    before it.
15. A CSV saved by Excel on a Western European Windows keeps its letters. On macOS and BSD servers a redirect from an old path with č, ř, ö,
    Cyrillic or Chinese letters is no longer damaged.

## 4.1.7 – nothing typed is lost (21 December 2026)

Two audits of the whole system – security, the administration, the builder, the public site, e-mails, quotes and customers, moves of
sites and the Claude connection – found 74 faults. None was critical; all but a few rare cases are fixed here, with the leftovers of
4.1.4–4.1.6. No migration (**database 149**); the minimum stays **PHP 8.3**. **MCP:** tools, parameters and descriptions are unchanged;
results gain `left`, `rows_left`, `older_versions`, `note` and `summary_in_note` where they apply.

**Security and privacy**

1. **Booking form: Enter books.** With two or more services it reloaded the page and put the name, e-mail and phone of the visitor in
   its address.
2. **Private links stay private.** Pages opened from an e-mail link (cancel or choose an appointment, newsletter, testimonial) no
   longer load analytics, custom head code or chat widgets, never appear among the addresses not found, and a browser
   or proxy never stores them (`Cache-Control: private, no-store`).
3. Made-up page numbers (`?page=999`) no longer fill the page cache. A damaged or crafted export is refused before it fills the disk.
4. **One e-mail belongs to one account:** Users and My account refuse an address another account has. Unblocking an account ends its
   old sign-ins. A refused action leaves no row in the change log.

**The administration**

5. **Products keep their parameters and variants** when they are saved in the administration; they are edited line by line.
6. **A form sent after the sign-in ended keeps what you typed** and offers the sign-in in a new tab. A half-written reply or note
   comes back when something else on the page is saved.
7. Saving says whether visitors see the result: a draft, hidden, scheduled, or on the site. A link from a notification e-mail opens its
   screen after the sign-in. Lists of enquiries and bookings keep their filter.
8. Enquiries and System status read well on a phone; phone numbers and e-mails are links; the quick search knows more words.

**Quotes, customers, bookings and e-mail**

9. **Nobody's lines or fields are overwritten by an older form:** quotes, deals, customers and companies say that somebody else has
   saved them meanwhile and keep what you typed.
10. Sending a revision of a quote ends the other sent ones, so the customer is not offered two at once. A price list saved by Excel keeps its notes.
    Merging two customers keeps both summaries whole.
11. **A mail server that does not answer no longer holds up the visitor,** System status warns as soon as messages wait for another
    attempt, and after an outage customers do not get outdated messages about a booking.
12. A refused booking keeps the service and the details. A confirmation after the cancellation deadline no longer offers it. Notices to
    the company come in the language of the site, booking messages in that of the customer.

**The public site**

13. **Form fields have a clearly visible outline** (contrast at least 3 : 1) – a small change of look on existing sites. Custom CSS can
    use the token `--ka-color-field`.
14. Forms in steps go on with Enter, ticked options survive an error, Back works after a form and in lists of collections, the store
    locator finds names without accents, and Tab stays inside an open pop-up.
15. **A replaced image shows at once** to visitors who have seen the old one.
16. Opening hours understand day names in Spanish, French, Italian, Portuguese, Chinese and Arabic.

**The builder, moves of sites and Claude**

17. The builder saves again after a new sign-in in another tab, and says when the canvas shows the unpublished look.
18. **Moves from WordPress** redirect old category and tag archives, keep tags in Chinese and other scripts apart, and take the lowest
    price of a product with variants. A moved site knows which images its news use.
19. Old addresses survive two moves of a collection with a rename in between; a redirect from an address with a query is refused with an
    explanation.
20. Over the Claude connection, `update_page` changes an assembled menu and refuses to hide the home page, `save_redirect` refuses
    loops, small edits of news no longer push older texts out of the history, and shared classes keep a background image.
21. An undone Claude session can be undone again to take the rows the first undo left.

## 4.1.6 – nothing overwritten, nothing deleted by mistake (20 December 2026)

The result of an audit of accounts, media, the builder and the operation of a site. Five findings could lose content, the rest are
medium or low; all are fixed here. No migration (**database 149**); the minimum stays **PHP 8.3**. **MCP:** tools, parameters and
descriptions are unchanged; `dropped` also names a heading or a text inside a list that was cut to its limit, and code.

**Media**

1. **Clean-up deletes only what is really unused.** It offered images of news after a site move, icons of the menu, earlier versions
   of documents, images and texts of collection categories, images of templates in other languages, and files of an autosaved
   news draft or of an open request to Claude.
2. **Replacing an image never loses the old one.** A WebP image replaced by a GIF or a PNG with a palette ended as an empty file. The
   new files now take their place only when all of them are written whole, also on a disk that is running full.
   A transparent image in a JPG gets a white background, not black.
3. After Replace, Media shows the new image at once and says that a browser may keep the old one for up to a month.

**The builder**

4. **Renaming a shared class keeps every header and footer as it is.** With more languages or variants, all of them were overwritten
   by one. Pop-ups and templates of collections are renamed too.
5. **"Overwrite with mine" after a conflict on Publish saves your version.** It saved nothing, and the next Publish put the other
   person's draft on the site.
6. **The first build published on a text page keeps the text it replaces** in the versions of the page, and a draft nobody has
   touched follows the newer text when the builder opens or Claude works on the page.
7. The builder asks before it overwrites a shared class that somebody else has changed, says when a text was cut to its limit
   (in a list such as questions or form fields once for the whole list), and a copy of a scheduled page no longer publishes itself.

**Accounts and operation**

8. **A whistleblowing reader in an own role keeps access** when the role or the account is saved again. Who lost it has it back.
9. **A security release that was only announced installs itself** once automatic updates are switched on or the fleet console allows
   it. One failed try on a pilot site no longer holds back the other sites for 14 days.
10. A failed daily clean-up of personal data stays reported until it works and runs again after an hour.
11. A form sent after the sign-in expired says so and does not count as a failed sign-in. A long translation of a news item is
    shortened instead of ending in an error.

## 4.1.5 – content, moves and newsletters under audit (20 December 2026)

The result of an audit of four areas that earlier ones left out: versions and the trash, moving a site and backups, newsletters,
and what visitors and search engines get. Two findings were high, the rest medium or low; all are fixed here. No migration
(**database 149**); the minimum stays **PHP 8.3**. **MCP:** tools, parameters and descriptions are unchanged; conflicts in
`undo_agent_session` gain a `reason`.

**Moving a site and backups**

1. **A page protected with a password stays closed after a move.** It used to arrive on the new site open to everyone, and the
   export held the hash of its password. It is now imported hidden and named in the result: give it a new password and show it. The
   export no longer holds page passwords or the code in the head of pages. **If you moved a site with protected pages before, check
   them on the new site** – this release does not find them for you.
2. **An interrupted import loses nothing.** After a database error in the middle of a batch, Continue skipped the batch without a
   word. It now imports the batch again.
3. **The daily backup notices visitors.** Bookings, job applications, sign-ups, reports and testimonials did not count as a change,
   so a site where only visitors were active was backed up once a week.
4. A blueprint exported after one of its facts was deleted can be applied again.

**Collections and addresses**

5. **Changing the address of a collection no longer empties its lists.** Lists, store locators, linked fields, pop-up rules, the
   menu of pre-orders and the screen follow the new address. So does a list filtered by a linked item when that item gets a new
   address. Restoring an older version of a build from before the change still brings the old address back.
6. **Items, categories and whole collections redirect from their old address**, as pages and news always did. When two collections
   swap their addresses, only the one that moved last redirects – rules for both would lead in a circle.
7. **Every item is on exactly one page of a paged list.** Items with the same order and name could be on two pages or on none, and a
   list that leaves out the item being shown skipped some.
8. A page that moves always redirects from its old address, also when a "gone" or temporary redirect was left there. The redirect of
   an item scheduled for later is temporary until the item is published.

**Newsletters**

9. **A scheduled newsletter never goes out empty.** When its news items were hidden or deleted meanwhile, it goes back to the drafts
   and its author gets an e-mail. The same when the Newsletter feature is switched off; one being sent is paused.
10. **Cancel scheduling says the truth** when the newsletter has already started.
11. After a change of the mailing service or its list, Send all confirmed subscribers really sends them all. The service is told
    about each subscriber once, also when two background runs meet.
12. The unsubscribe link opens in the language of the newsletter, and in the default language once the site no longer has that one.

**Trash, versions and undo**

13. **Undoing a Claude session leaves newer content alone.** It could overwrite a category created meanwhile at the same address, or
    end in an error. A collection or a collection category Claude created was deleted with the items, subcategories and page templates
    people had added to it; it now stays when something of theirs is in it. Undo puts back the rest and lists what it could not put back and
    why, including what was deleted for good. A tag Claude created is still removed, also from the news people gave it to.
14. **A scheduled page or item restored from the trash stays hidden.** It could publish itself by its old schedule.
15. The address of a language version shows its live home page, also when an older translation of it is in the trash.

## 4.1.4 – the quiet failures that were left (20 December 2026)

No migration (**database 149**); the minimum stays **PHP 8.3**. **MCP:** tools, parameters and descriptions are unchanged;
`import_wordpress` can list nameless icon links under `skipped`, and `save_classes` and `build_from_html` keep a background image.

**The public site**

1. **A short database failure no longer leaves wrong information on the site.** A page could say "open now" on a holiday, or lose
   the facts of the business or the booking form, and keep showing that from the cache for several minutes. Now the page leaves out
   what it could not read, the next visitor gets the whole page again, and the error log says what happened.
2. **Opening hours past midnight on Google.** Hours such as 18:00–2:00 were sent to the Google Business Profile as closing on the
   day they opened. They are now sent as closing on the next day. The structured data of the site was right and stays.

**Enquiries and job applications**

3. **Reopening a closed deal** could leave one enquiry with two open deals. Kaleta now refuses and says which deal is open.
4. **The form of a job opening cannot be hidden by a style change** published by somebody without access to job applications.
5. Settings and the record of processing say that an undecided application with an interview ahead is not deleted before it.

**Building and moving sites**

6. **A class keeps its background image.** When a class was saved through Claude with `background-image: url(/media/…)`, the image
   was dropped. A later rule without an image keeps it and the answer says so; `background-image: none` removes it. The shorthand
   `background: url(…)`, full addresses, and images for hover or smaller screens are still left out and reported.
7. **New ready-made collections** (branches, jobs, events and others) show a line with a label only when its field is filled in.
   Lines that join several fields show when at least one is filled. Existing collections stay as they are.
8. **Links that are only an icon** keep their name in a move from WordPress, and the import says how many have none. A photo
   that links to another page and stands alone in a paragraph is no longer removed, also when a text is saved.
9. **Old addresses `/?p=12`, `/?page_id=12` and `/?lang=en`** can be redirected by hand, from a CSV file and through Claude.
   Until now only an import could write them.
10. An image fetched from an address may have 20 MB, as an uploaded one; it was 15 MB.

**Small security improvements and wording**

11. Names of downloaded CSV files are cleaned, and the phone version of a background image is never looked for outside the folder
    of the site. Claude still may not change the site e-mail, but the refusal now says where to set it.

## 4.1.3 – nothing disappears without a word (19 December 2026)

No migration (**database 149**); the minimum stays **PHP 8.3**. **MCP:** tools, parameters and descriptions are unchanged; the
answer after publishing a hidden page gains `visible: false` with a message, the preview of `import_wordpress` can list gallery
photos under `skipped`, and the check after a build write knows two more findings.

**What changes on existing sites without an edit**

1. **An empty field leaves no empty piece on the page.** A heading, list, quote, rating or counter filled from a `{{field}}` is
   left out when the field is empty. Until now visitors got an empty heading, a quote nobody said, or "Rated 0 out of 5" – a false
   statement about the business. The builder still shows the element, the value 0 counts as filled, and Text elements stay.
2. **A related list inside a row of another list shows nothing when its field is empty.** It used to show the whole collection.
3. **A rating can take its number from a field.** Saving cut `{{stars}}` after four characters, so every such rating said 0. A
   rating saved before this release has to be given its field again; until then it is missing on the page of an item.

**Building and moving sites**

4. **A photo gallery comes over whole.** A figure with several photos became one image without a word – in every WordPress or
   website import and in `build_from_html`. It is now a Gallery with the descriptions of the photos, and an image in a link keeps
   the link. Pages imported before are not repaired: compare their galleries with the old site.
5. **The WordPress import says what the galleries lack**: photos that are not in the export, galleries that do not say which photos
   they show, and links or captions that are left out.
6. **Cards, sentences and lists survive the conversion from HTML.** A link with several texts is a card instead of a button with the
   words run together, a sentence with bold words or a link stays one paragraph, and a list with a class keeps its links.
   A link with only an icon in it takes its name from the HTML (`aria-label` or `title`) as its text.
7. **The check before publishing** names a label that prints over an empty field ("Phone:") with the condition to set, and an
   anchor inside a component, which is never written to the page.

**The public site**

8. **A page with a failed part is not kept in the cache.** One lost connection to the database could show every visitor a page
   without its header or form for five minutes. After an update visitors get the new pages at once, too.
9. **Behind Cloudflare, visitors no longer share one limit** for forms, newsletter sign-up, search and downloads. It needs
   Settings → Firewall → The site runs behind: Cloudflare; System status now warns when that is missing. On such sites some
   visitors of the day of the update are counted twice in the statistics. Other sites count as before.
10. `publish_build` says when the page is still hidden, and `migration_report` no longer reports a missing description on items
    whose page prints one.

## 4.1.2 – security and reliability (19 December 2026)

The result of an audit of everything new since 4.0.11 and of bookings, enquiries, sales and access rights: no critical or
high finding, six medium ones and a number of small ones, all fixed here. No migration (**database 149**); the minimum stays
**PHP 8.3**. **MCP:** tools, parameters and descriptions are unchanged; some answers are stricter – see 10, 12 and 13.

**Enquiries and mail**

1. **One dead address no longer stops a notification for everyone.** When the mail server refused one of several recipients
   of a form, nobody got the message. The others now get it; the refused address is named in Settings → Mail and System status
   warns for seven days. A long list of recipients is also kept whole for later attempts.
2. **A form sent twice is one enquiry.** A double click stored the enquiry and sent every e-mail twice. The same message from
   the same page within ten minutes now gets the thank-you again and nothing else happens. Answers without a contact, a file
   or a longer text (a poll) are all kept: they may come from two people in one office. A choice written as a number
   ("1" to "5") is no longer refused.
3. A customer is asked for a testimonial once, also when two colleagues click at the same moment.

**Bookings and pre-orders**

4. **Pre-orders: a hand-out marked by mistake can be taken back.** The order returns to ready for pickup, its payment leaves
   the totals of the day and the history keeps both steps. "Not collected" can be taken back until the pickup time is over.
5. **The time kept free after an appointment is really kept free**, also when the next customer books a service without one.
6. **A Booking element fixed to a person or service that was switched off** offered times and refused every booking. It now says
   that there are no free times, and the check of the page tells the owner why.
7. **Hours that close at midnight or later** ("17:00–01:00", "11:00–00:00") gave no evening pickup times, no booking times and
   "Closed now" in the evening. They now count until the end of the day, also for the reply time a form promises. "9–5"
   written for 9–17 is still no range through the night.
8. Accepting a booking request can no longer collide with a booking made at that very moment, and an appointment confirmed
   shortly before it starts gets no second e-mail as a reminder.
9. The pre-order limits per internet address and per e-mail hold also for orders sent at the same moment. Behind
   Cloudflare pre-orders and bookings count the visitor, not the address of the proxy, which many visitors share.

**Customers and quotes**

10. **A product variant without a price never takes the price of another product's variant with the same code** ("M", "100W").
    A code that several products share no longer names a product by itself: in the editor pick the product from the list, in a
    CSV file fill in the code of the product too.
11. **A revision of an expired quote gets a fresh validity**, and a quote whose validity has passed is not sent. Merging two
    contacts keeps the price list agreed with the customer and their only e-mail address, and an enquiry gets one open deal
    also when two people create it at once.

**Access and security**

12. **`find_claims` needs the right to Business details**, as its screen does. Until now any connected account of the team could
    read sentences from unpublished news and hidden pages with it.
13. `update_settings` refuses a shorter `cookies_log_months`: it deletes records of consent, so an administrator confirms it in
    the administration. `delete_enquiry` also clears the enquiry's deliveries still waiting for a webhook or a connector.
14. Claude can always pause a newsletter that is being sent, also over the limit of changes. The change log calls it
    `stop_newsletter`.
15. **The form on the item template of a jobs collection** is protected like the other job application forms: without the right
    to Applications nobody changes who receives them.
16. Internal files opened from a link on another site ask first, like CVs. The palette forgets the recently opened records at
    the sign-out; the list is now kept for one browser tab.
17. New backups are readable by the site only, not by other accounts of the server. Where PHP runs as another user than the
    hosting account, the backup stays readable over FTP – the way back when the administration is down.
18. A download from an off-site FTP storage stops once it passes its limit. `install.sql` of an add-on may hold only plain
    `CREATE TABLE` statements with the options listed in [EXTENSIONS.md](EXTENSIONS.md).

## 4.1.1 – pre-orders can be set up before opening, and a new e-mail goes out at once (18 December 2026)

No migration (**database 149**); the minimum stays **PHP 8.3**. **MCP:** unchanged.

1. **A new e-mail no longer waits behind older ones.** After its answer a request sent the ten oldest messages due in the
   mail queue, not its own. While ten or more older messages waited for another attempt – after the mail server had been
   down – a new password link, an instant notification or a hidden copy of a form was not tried until the background
   jobs had worked through the older ones. Now a request sends what it queued itself; the older messages stay with the
   background jobs. No message was lost: each stayed in the queue until its turn.
2. **Pre-orders: dishes keep their headings when the categories of the menu are hidden.** A menu without category pages
   gave one long list of dishes. The order form now groups them by the name and order of the category either way; a dish
   that also has a visible category stays under that one. The form links to no category page.
3. **Pre-orders: the form can be set up while it is paused.** Visitors still see only the text for a pause. Signed-in people who
   manage the site (Pre-orders, Pages or the appearance), the builder and signed draft previews now get the whole form with
   a notice; every order is still refused until the pause is switched off.
4. **Pre-orders: an order sent from a draft preview returns to that preview.** From the preview of a hidden page it ended
   on a "not found" page; now the form says that it is not published yet and that no order was saved.

## 4.1.0 – pre-orders for pickup (18 December 2026)

The first minor release of Kaleta 4: from any 4.0.x release it installs like any update, in one step. **Database 149** (migration 0149:
`ka_preorders`, `ka_preorder_items`, `ka_preorder_slots`, `ka_preorder_log`); the minimum stays **PHP 8.3**. **MCP:** the
same tools, parameters and descriptions as 4.0.14, and the server instructions are unchanged; results only gain keys:
`find_personal_data` counts `preorders` under `found`, `processing_record` has a `preorders` row under `retention`, and the
check returned after saving a build can name a Pre-order element that shows nothing. The builder schema knows the new
element `predobjednavka` (`preorder`), and `list_events` can return the type `preorder.created`. The pre-order settings
are set in the administration only, not with `update_settings`.

1. **Pre-orders for pickup** (a new feature, off until switched on in Features). A restaurant takes orders of dishes from
   its menu collection for a pickup time on a later day. The **Pre-order** element shows the dishes with their prices, the
   days and pickup times with free capacity, and the payment at the counter – card, QR payment or cash. Orders close at a
   set hour on the day before. The customer gets a confirmation with the order number and a link to cancel it. A slot
   holds as many orders as you set, also when two visitors order at the same moment; a form sent twice makes one order.
   Fixed limits: 50 portions of a dish and 200 in an order, 3 open orders per e-mail address, 5 orders an hour and 20 a
   day from one internet address – over the order or e-mail limit the customer is asked to call, over the address
   limit to try again later; the form never takes more than 50 portions of a dish.
   The QR payment is offered for a Czech account (checked by its check digits) and prices in Kč or CZK.
2. **Workspace → Pre-orders** shows a day for the kitchen: what to make in total, the orders by pickup time and a print.
   At the counter an order is handed out with its packaging and the money actually taken, marked not collected or
   cancelled with an e-mail to the customer. The packaging can be saved on the order before the hand-out: the QR code
   then asks for the food and the packaging (its caption says what it contains), the hand-out starts from that amount,
   and the money of the day counts packaging only for orders handed out.
3. **Every hour** orders not collected after their slot are marked, and after midnight the list of the day can go to the
   kitchen by e-mail. Pre-orders are kept as long as enquiries, counted from the pickup day, and are part of the
   personal-data search and erasure.
4. **Around it:** the daily automatic backup also runs after new pre-orders (customers order over a weekend while nobody
   works in the administration), and restoring a backup says how many pre-orders it loses. The event log records each
   order by its pickup time only – never the customer – and Claude's change journal never keeps pre-orders. An export of
   the site carries neither the orders nor the pre-order settings (the account for QR payments and the kitchen's e-mail
   belong to the live business). The ready-made role *Office / sales* includes Pre-orders, the site audit lists a
   Pre-order element that shows nothing, and the Pre-order element keeps what the visitor filled in when the form comes
   back with an error.

**3.61 is still unsupported** (since 16 December 2026); sites on 3.x update to 4.x. Fixes now come as 4.1.x releases.

Going back to 4.0.14: the database stays at 149 – 4.0.14 runs on it, and System status says the database is ahead of the
release. Pre-orders stop there: the Pre-order element is left out on the site and dropped from a page saved in the
builder, the Pre-orders feature is forgotten when Features are saved, the customers' cancel links lead to a page not
found, and nothing marks, lists, deletes or erases pre-orders – not the hourly job, the retention, nor the personal-data
search. Hand out or cancel the open orders before going back; the orders stay in the database and come back with 4.1.0.

## 4.0.14 – positions of stores found from their addresses (18 December 2026)

**Database 148** (no change, no migration). **MCP:** one new tool, `geocode_collection_items` (a full connection only;
it is offered on demand, so it adds nothing to the focused tool sets); every existing tool keeps its parameters, keys and
description, and the server instructions are unchanged. The Branches preset's hint for Claude has one more sentence. The
update manifest can carry a signed `geocoding` field (signature v4, `podpis4`); sites before 4.0.14 ignore it and verify
v2 and v3 as before.

1. **Positions from addresses.** A collection with an address field (key `address` or `adresa`) and a location field –
   the Branches collection of a store map, for example – has **Positions from addresses** on its items screen, and a
   finished import that left items without a position links to it. The screen says how many addresses would be sent and
   roughly how long it takes; nothing happens until a person presses *Find positions*. The store map then needs no
   coordinates typed in. Editors and administrators with the Collections section can run it; the first run, which adds a
   field to the collection, needs an administrator.
2. **What leaves the server, and only on request:** the addresses of the items without a position – nothing else, and no
   visitor data – go from the site's server to OpenStreetMap Nominatim (run by the OpenStreetMap Foundation), one per
   second, with the site's address as the referrer. There is no setting and no background job: it runs only when a person
   presses the button or Claude calls the tool. Use it for addresses of businesses, never of private persons. Answers are
   kept on the server (`storage/geocode/`), so a second run asks only for new addresses; the privacy processing record
   lists the transfer once the site has used it.
3. **Nothing typed by hand is overwritten.** A filled location stays as it is. The first run adds a choice field
   *Location accuracy* (exact address, street, town only, checked by hand); an address found only as a street or a town
   says so. The review table lists missing and approximate positions first, each with *Check on map* (openstreetmap.org),
   and a position typed there is saved as checked by hand; a position cleared there stays empty once the collection has the accuracy field (without it – before the first run, or with
   30 fields or the key taken by another field – the next search looks it up again). A position that changed
   while the table was open is never overwritten by it. An address the map does not know is retried with its town (a
   town, a village or a postcode area only – never a country or a street elsewhere), and only addresses in the company's
   country are searched when it is set. If Nominatim refuses, cannot be reached or gives no proper answer, or the answers
   cannot be stored on the server, the run stops and says so; what was found until then is kept.
4. **Claude can do the same** with `geocode_collection_items`: `dry_run` says how many addresses would be sent and sends
   nothing; a run handles one batch and says how many are `left`, so Claude calls it again until none are. A drafts-only
   connection cannot use it.
5. **Kaleta can switch geocoding off for every site** if the OpenStreetMap Foundation asks: a `"geocoding": false` in the
   signed update information turns the button and the tool off at the next update check. Every 4.x manifest states it;
   it counts only when the publisher's signature covers it, so a copy of the update source cannot add or alter it, and a
   copy with the field removed changes nothing – the site keeps what the last signed statement said; an older statement
   than one the site has already seen from the same source (on either channel) changes nothing either.
6. **Fixed from 4.0.13:** a class named only in a Collection list's group fields (or its value classes) now waits in the
   draft look like any other new class, and its background image goes public when the page is published, instead of
   staying behind until it is approved in Media.

**3.61 is still unsupported** (since 16 December 2026); sites on 3.x update to 4.x.

Going back to 4.0.13: nothing to do – the database is the same. The *Location accuracy* field and the positions found
stay; only the screen and the tool are gone.

## 4.0.13 – store map: a list in groups, a ready-made Store map section, positions from imports (16 December 2026)

**Database 148** (no change, no migration). **MCP:** the same tools and descriptions as 4.0.12. The `collection_list`
element of `builder_schema` has seven more fields (`group_field`, `group_tag`, `group_kicker`, `group_other`,
`group_class`, `group_heading_class`, `group_kicker_class`) and its *Maximum items* goes up to 500; `insert_section` knows
the section `mapa-pobocek`; the Branches preset has a `region` field; `import_wordpress` can list `half_location` among
what it skipped.

1. **A Collection list can show its items in groups** by the value of a field – stores by region or district, products
   by type, events by year or type (a short text or choice field). Each group gets its own heading (h2, h3, h4 or a plain line), optionally a small text above
   it, and the list's grid. Items without a value come last, under a heading of your choice or none. A new value makes a
   new group by itself. A list now shows up to 500 items (before: 100).
2. **A ready-made "Store map" section** (Add → Sections → About the company): the Store locator as a map beside a panel
   with search and *Nearest to me*, and below it every store, grouped by region. It picks the site's Branches collection
   by itself – or, on a site moved from WordPress, the one collection that has a location field. The old "Branches"
   section stays.
3. **Branches collections have a Region field**, and a new Branches collection gets the store map as its list page.
   Existing collections and pages are not changed: add a Region field by hand (key `region`, or `oblast` as the Czech or
   Slovak label gives it) for the Store map section to group by it, or choose any field under *Groups → Group by field*.
4. **Positions come in with imports.** A CSV or JSON file with latitude and longitude columns, or a WordPress export with
   latitude and longitude fields (for example of a store locator plugin), fills one location field. A row with only one
   half, or with a value that is not a position, keeps the position the item already had; the CSV preview lists such rows
   and the WordPress import counts them.
5. **The build check says more:** a Collection list with no collection chosen, a group field the collection does not
   have, more than 500 items of one language in a grouped list, and a Store locator with no collection or with no store
   located yet. The Store locator itself now hides the map and *Nearest to me* until a store has a position – also on
   existing pages – and a side panel layout shows the plain list until then.
6. **Classes used for the groups count everywhere:** renaming a class, *Where is it used*, exporting a page and inserting
   a library section see them like any other class.

## 4.0.12 – an in-between upload no longer runs a newer release's database changes, and a killed rollback is reported (15 December 2026)

**Database 148** (no change, no migration). **MCP:** the same tools, parameters, keys and descriptions as 4.0.11; the
*Database structure* row of `get_health` can say that the database is ahead of the installed release.

1. **A newer release's leftover database changes never run.** When an update was cut off and an older version was then
   uploaded by FTP, the site could run database changes meant for the newer version. A database change now runs only up
   to the database version written in the release on disk. Once the upload is complete, the files the newer version left
   behind are removed. This works when the version you upload is 4.0.12 or newer.
2. **A rollback the server killed is reported.** If the server stops an update while it is undoing itself, visitors see
   the maintenance page. The regular background-task (cron) address now reports this for updates started from 4.0.4 on:
   an alert e-mail goes out if alerts are switched on, and the dashboard shows it first. Nothing else runs while the site
   is in maintenance. The site opens again by itself only once every file verifiably belongs to one release.
3. **System status is honest about a database ahead of the files** ("ahead of this release; nothing to do") instead of
   calling it up to date – the normal state after a cleanly rolled-back update.
4. **Steadier release checks:** the failed-update and broken-migration tests give their deliberate failure a database
   version, so they keep testing a real failure under the new rule.

## 4.0.11 – the store map in every language, error messages that no longer hide, and counts that read right for one (15 December 2026)

**Database 148** (no change, no migration). **MCP:** the same tools, parameters, keys and descriptions as 4.0.10. A real
database failure behind `read_notebook`, the personal-data search or preparing social post drafts now answers an error
instead of an empty result.

1. **The Store locator's map appears on pages in other languages.** On a page of a language version (`/en/…`) the map
   loaded its files from a wrong address and *Show map* did nothing – since the Store locator arrived in 2.11. The
   folders `image/` and `media/` are now shared by every language version, like the files in them. A site that worked
   around it with a redirect from `/en/image/vendor/leaflet/…` can delete that redirect.
2. **Old safety catches no longer hide database errors.** Code kept for databases older than 4.0 answered "nothing here"
   when the database failed – in the booking reminders and retention, the personal-data search, Claude's notebook,
   social post drafts, the Claude connection status and the Ask Claude card. Background jobs that fail are now listed in
   System status; erasing someone's personal data reports an error instead of success when it could not check their
   bookings; the status cards, the news edit form, the Bookings list and the first answer of every Claude conversation
   (`site_info`) stay on screen and write the error to the log; a news item is still announced when its post drafts fail.
3. **More counts read right for one:** the multi-site console (*Sites without a customer: 1*, *Things waiting on the
   sites: 1, urgent: 0*), the domain and certificate warnings (*days left: 1* instead of *in 1 days*), the Media
   clean-up, retention, collection imports, Google locations and internal folders.

## 4.0.10 – safer interrupted updates, a booking calendar that opens on a free month, and steadier checks (14 December 2026)

**Database 148** (no change, no migration). **MCP:** the same tools, parameters and descriptions as 4.0.9; the list of
event types gains `interviews.zone_failed`.

1. **An interrupted update is judged by the files on disk.** Some hosts keep old copies of Kaleta's program files in
   memory. On such a host, a major update the server cut off half-way could start its database changes before its files
   were complete. Kaleta now reads its version from `system/bootstrap.php` on disk, and clears PHP's file cache after every
   rolled-back update. The protection applies to updates *from* 4.0.10 on – installing 4.0.10 itself still runs the check
   of 4.0.9.
2. **A rollback that was itself cut off has a way out.** When the new release is uploaded again in full (over FTP) and
   `storage/udrzba.lock` is deleted, Kaleta finishes its database changes by itself; System status says exactly that.
3. **The booking calendar opens on a month with a free day.** On a month's last afternoon (or a fully booked month) the
   form showed a month where nothing could be picked; it now moves one month forward by itself. The arrows still work.
4. **Interviews after a time zone change:** interviews of rejected applications are no longer counted among those to
   announce again (their calendar entry is still corrected quietly). With Applications switched off nothing is announced.
   If the interview step fails, the time zone change still completes and the screen says what to check.
5. **Counts read right for one:** the newsletter form (*Confirmed subscribers: 1*, *Send to subscribers (1)*), *Seen by*
   in Extensions and *Reviews on Google* on the website.
6. **The background video's pause button** tells screen readers its state once, by its label.
7. **The guide** says that a wide photo in a tall section can look softer on a phone.
8. **Steadier release checks:** the settings, update and speed checks no longer fail by chance (background jobs held
   during the settings check, a warm-up before the first speed measurement, the update test reads files fresh), and the
   booking test no longer depends on the date.

Going back to 4.0.9: nothing to do – the database is the same.

## 4.0.9 – interviews after a time zone change, Move to Interview, Ctrl+S and a pause button for background videos (12 December 2026)

**Database 148** (no change, no migration). **MCP:** unchanged – the same tools, parameters, keys and descriptions as 4.0.8.

1. **A corrected time zone reaches the applicant's calendar.** Interviews keep their clock time when the time zone changes
   in Settings → General, but the calendar entry an applicant already got still named the old moment. Now every planned
   interview ahead that the applicant was told about (or whose e-mail is still waiting to go), and whose moment really
   moves, is marked: the message after saving says how many interviews to announce again, an e-mail still waiting with the
   old time is taken back, and **Write to the applicant** on each sends the corrected calendar entry. Nothing is sent by
   itself. A change between zones with the same clock (Prague and Berlin) touches nothing.
2. **Move to Interview.** When the last interview of an application still *Invited to interview* has ended and no other
   round is planned, the interview offers **Move to Interview** – one click instead of the status menu (the folded list of
   earlier interviews opens so you see it). A click from an old page, after the application was decided or another round
   planned meanwhile, changes nothing and says so.
3. **The interview calendar** shows the place of each interview (or *Video call*), opens that very interview on its
   application and offers **Change** for an interview still ahead.
4. **The date of an interview** can be picked from today up to a year ahead – the same limit saving always had.
5. **Ctrl+S** (⌘S on a Mac) saves a news item or a collection item and keeps it open, like *Save and continue*. Pressing it
   twice saves once.
6. **A background video has a pause button** for visitors, and the calm mode of the accessibility toolbar stops it, like
   reduced motion in the device settings.
7. **Phones get the smaller background image.** A section's background image comes to a phone as its 1200 px file when
   that file is sharp enough there, so the page loads faster; a portrait photo, an image at its original size and a
   pattern keep the original. The preload of the first section names the same file.
8. **Site appearance tells current colours from a current style.** A style whose colours match the site but whose fonts
   differ – a site from before 4.0.8 keeps the system font where the style now has Google Sans – is marked *current colours*,
   and a note says which fonts clicking it would set. Under the font choice, Site appearance says which letters Google Sans
   has.
9. **A correction to 4.0.8:** its note said that with Google Sans "a new site in any of Kaleta's languages is in one font".
   That was too broad. Google Sans has Latin (with Vietnamese), Cyrillic, Greek, Hebrew and Arabic letters; Chinese,
   Japanese, Korean and Hindi are shown in the device's own font.
10. **Checked on MariaDB too:** the release check runs the tests of applications and interviews on MariaDB 10.6 and 11.4
   on every push, not only on MySQL.

Going back to 4.0.8: nothing to do – the database is the same. Ctrl+S, the pause button, the smaller background file on
phones, Move to Interview and the place in the interview calendar disappear; interviews already marked after a time zone
change still offer *Write to the applicant* there.

## 4.0.8 – interviews of job applications (9 December 2026)

**Database 148** (migration 0148: the tables `ka_interviews` and `ka_interview_people`). **MCP:** new tools `list_interviews`
and `save_interview`; `get_application` adds `interviews`, `reply_to_application` the optional `interview`, `my_work` the list
`interviews` (without applicant names), `update_application` to rejected or hired adds `interview_still_planned`; the status
value `invited` is accepted and returned. Existing tools, parameters and keys unchanged.

1. **Plan an interview on the application:** the date and time, the length, a place or a video link and the colleagues taking
   part – any active account. Another interview, a booking or an absence of a colleague at that time is a warning, never a
   block. Several rounds are several interviews.
2. **Nothing goes to the applicant until you send it.** After saving, Kaleta offers the e-mail in the applicant's language,
   ready to edit, with a calendar file; a change and a cancellation update the same entry in the applicant's calendar. The
   calendar file names the site's reply address as the organiser, so the applicant's calendar answers never go to a
   person's own mailbox; replies to the e-mail go to the sender. Until
   the e-mail goes, the application says that the applicant does not know yet. **The applicant already knows** records a
   call instead. An e-mail that could not be delivered is reported to the person who sent it. The file can also be
   downloaded for your own mail program.
3. **A new status, Invited to interview,** between Reviewed and Interview. *Invited to interview* means the applicant was
   asked to come; *Interview* now means the interview took place or the team is deciding after it, and only a person sets it.
   The first invitation – by e-mail or "The applicant already knows" – moves a new or reviewed application to Invited to
   interview; planning, moving, cancelling and time passing move nothing. Existing applications keep their status. The
   board has seven columns and the list a tab *Invited*.
4. **The old invitation template** stays for applicants who should suggest a time themselves. It is now called "Invitation –
   the applicant suggests times" and sets Invited to interview instead of Interview.
5. **The colleagues taking part** get a notification when they are added, when the time changes and when the interview is
   cancelled – never the one who made the change – and one reminder from 7:00 the day before. They see their interviews in
   My work. Someone without Applications sees the time, place, position and application number, never the applicant's name.
6. **The tab Interviews** shows all interviews by week or month, filtered by position and colleague.
7. **Rejecting or hiring with an interview ahead** does not cancel it; the message says so and offers it. Deleting an
   application deletes its interviews: the colleagues taking part in one still ahead get a notification that it is cancelled
   (the time and position only), the applicant is not told. The retention keeps an undecided application with an interview
   ahead.
8. **Claude** can list and plan interviews and sends the e-mail only after you confirm its exact text, date and place.
9. **The count changed:** the statistics column *Interview* is now *Invited*, and the monthly report line "Invited to an
   interview" counts each application once, in the month of its first invitation (without an invitation, in the month it got
   the status Interview, as before). Months before the update counted the status Interview, so the months around it mix both.
10. **Google Sans** (SIL Open Font License, served from your own server like everything else) is the font of the whole
   administration, the login and the installer, headings included, instead of Bricolage Grotesque. Sites can pick it in
   Site appearance for headings and text, and it is the default of new sites: every style and starter site uses it for the
   text, and for the headings where the style had the system sans-serif. Existing sites look exactly as before – a site
   that never chose it does not download it. It comes with Latin, Vietnamese, Cyrillic, Greek, Hebrew and Arabic letters, so a new site in
   any of Kaleta's languages is in one font; a page downloads only the files its text needs.

Going back to 4.0.7: interviews are not shown there and nothing is sent or reminded; they come back with 4.0.8. 4.0.7 does not
know the status Invited to interview – such applications appear under New on the board, the tab counts are too low and saving
the Handling form sets them to New. Before going back, move them to Interview with this statement (with your table prefix if it
is not `ka_`): `UPDATE ka_applications SET status = 'interview' WHERE status = 'invited';`

## 4.0.7 – texts of a page on a phone, and a news page laid out your way (9 December 2026)

**Database 147** (no migration). **MCP:** the element Page content adds `without_header`; the preview link of the part `news_item`
opens a news item instead of the news list. Tools, parameters and existing keys unchanged.

1. **Change the texts of a page on your phone.** The builder needs a larger screen, but on a phone it now offers "Change the texts":
   headings, texts, button labels, lists, quotes, questions and other texts of the page in one form, section by section. Save a
   draft or, with the right to publish, publish straight away. Bold text, links and lists stay and only what you changed is written.
   When somebody changed the page meanwhile, nothing is overwritten and what you typed stays in the form. Pictures, the links of
   buttons, forms and the layout are still changed in the builder on a computer.
2. **The News item wrapper can place the title, date, category and cover itself:** `{{title}}`, `{{date}}`, `{{category}}`,
   `{{category_url}}`, `{{image}}` and `{{image_caption}}` in headings, texts, links and images; the Czech names work too. A switch
   in the element Page content then leaves out the news item's own title, date, category, author and cover. The author has no
   placeholder. The builder shows a real news item, or a sample on a site without news, and warns before publishing when the page
   would have no main heading or two.
3. **"Show only when filled" works in that wrapper** for the same fields, for example a section only for news with a cover. Existing
   wrappers look the same, with one exception: an element with such a condition was never shown until now and will appear.
4. **The background image of a page's first section loads sooner** – in our test on a simulated phone by about 150 ms on slow 4G and
   65 ms on fast 4G. In exchange the first text can appear slightly later on a slow connection: about 40 ms in the same test, about
   120 ms on a server without HTTP/2. The image and its quality stay the same.
5. **Counts in the administration read correctly for one** in the most common places: "Requests waiting for your answer: 1."

Going back to 4.0.6: first restore an earlier version of a News item wrapper that uses the placeholders; 4.0.6 would print them as
plain text.

## 4.0.6 – everyday business work: booking requests that do not get lost, a newsletter copy, the enquiry of a closed deal (8 December 2026)

**Database 147** (no migration). **MCP:** `my_work` adds the list `bookings_waiting` (without customer names), also counted in
its `total`; `list_bookings` and `get_contact` add the key `expired`. Tools, parameters and existing keys unchanged.

1. **A booking request whose time has passed** can no longer be accepted, in the administration or by Claude – before, the
   customer could get a confirmation of a time already gone. Other times can still be proposed, and the customer can pick a
   proposed time that is ahead. The menu badge counts only requests that can still be accepted; Bookings says how many of the
   others are open.
2. **Requests nobody answered are closed by Kaleta**, a day after their time and every proposed time ended, as "expired without
   an answer". The customer gets no e-mail. Requests left open in the past are closed after the update as well, at most 200 an
   hour. The monthly report counts them on their own, not as declined or waiting; saved reports do not change. One event
   `booking.expired` per run.
3. **Waiting booking requests** have a tile on the Dashboard and a list in My work, for people with the section Bookings.
4. **Book an appointment** on an enquiry and on a customer opens a new booking with the name, e-mail and phone filled in. Details
   left from a refused booking no longer appear in the next one.
5. **Duplicate a newsletter** as a new draft, also one that was sent: the subject, texts, news, button and language. The copy goes
   to everyone confirmed until you choose otherwise; the schedule and results stay with the original. News items that are not
   published now are left out and the page says so.
6. **The newsletter form keeps the chosen news:** saving used to drop, without a word, chosen items that were not among the 40
   newest, and their order.
7. **A closed deal** offers to resolve the enquiry it came from when that one is still open. Nothing is resolved by itself.

Going back to 4.0.5: requests closed by Kaleta are shown there as declined; nothing reopens and nothing is sent.

## 4.0.5 – visitors and search engines: language pairs, photos from the keyboard, AI answers without training; the administration on a large monitor (7 December 2026)

**Database 147** (no migration). **MCP:** `update_settings` takes the value `search_only` for `ai_crawlers`; tools, parameters,
existing values and results unchanged.

1. **News list in more languages:** the lists of the language versions name each other for search engines (hreflang) and the
   language switcher leads from one list to the other, not to the home page. Translations of news items and categories are
   named by their final address, not by one that redirects. Pages with a password, pages left out of search engines and
   unfinished language versions are not in the set; the visitor's language redirect works there as before.
2. **Photos open from the keyboard:** a photo in a gallery or a text is reached with Tab and opened with Enter or Space; after
   closing, the focus is back on it. An image inside a button, a label or a summary no longer opens the viewer.
3. **AI crawlers, a third choice:** AI answers may cite the site, training robots are asked to stay away. The list of robots
   follows what their operators publish, so **"disallow" now covers more of them** (among others Claude-SearchBot,
   meta-webindexer, Amzn-SearchBot, MistralAI-Index, DuckAssistBot). Google has one switch for training and for the Gemini
   app, so under the third choice Gemini may not cite the site; Google Search is not affected. It is a request in robots.txt,
   not a technical protection.
4. **Browser toolbar in dark mode** takes the dark background, also after the visitor's own choice of the look.
5. **Pages as plain text:** `/<page>.md` is the published text of a page without the navigation, for language models, as news
   items have it; `llms.txt` links to it. Only pages search engines may index have one – never a hidden, scheduled or trashed
   page or one with a password. Business details and components are in the text; a page whose content it cannot hold (a list
   from a collection or of news, a store locator, booking, custom HTML…) has none and `llms.txt` links the page itself, as before.
   The existing switch in Settings → SEO and GEO governs both.
6. **The administration on a large monitor** uses the width: content grows up to 1920 px and is centred beside the menu with
   the same left edge on every screen, and from a 1800 px window independent sections stand side by side. Text and fields keep
   a readable length. Laptops, tablets and phones are as before, except that the buttons in the list of backups no longer
   stack under one another.

Going back to 4.0.4: the third choice for AI crawlers works there as "allow", and saving Settings → SEO and GEO stores "allow".

## 4.0.4 – reliable operation: a cut-off update is finished, one bad file does not stop the off-site copy, an undelivered reply is told (7 December 2026)

**Database 147** (no migration). **MCP:** tools, parameters and results unchanged.

1. **An update the server cut off half-way** used to leave files of two versions without a word. Kaleta now notices it, records
   the event `update.interrupted` (it reaches the alert e-mail), shows it in System status and in Backups and updates, and the
   update can be run again: it continues where it stopped, and when it fails, the site returns to the last complete version.
   An automatic update finishes by its usual retries. Migrations wait until the files are complete. It protects updates
   started from 4.0.4 on; the update to 4.0.4 itself is still done by the older version. Leftovers of older updates in
   storage/cache are deleted after a day.
2. **Off-site copies:** a file the storage refuses or the server cannot read no longer stops the copy of the others. After
   three tries it is left out and tried once a day, or when it changes. Settings → Backups names the first one; System status
   and the fleet console show the problem. Create backup now tries such files again.
3. **Servers that cannot send the page before background work** (no FastCGI or LiteSpeed, typically mod_php): a visit gives
   the background jobs 2 seconds instead of 8 and at most two e-mails, and off-site copies of files are left to cron. System
   status says so and asks for cron when none runs. Other servers work as before.
4. **A reply to an enquiry or a quote that could not be delivered** rings the bell of the person who sent it – or of the person
   responsible, when the sender no longer has access. A resolved enquiry goes back to in progress, unless somebody has worked
   on it since. The notification carries no customer data.
5. **Change log:** a bulk action in Enquiries writes one row per enquiry with its number.

Going back to 4.0.3 needs nothing; finish an interrupted update first.

## 4.0.3 – 4.0.1 and 4.0.2 in one release (7 December 2026)

**Database 147** (no migration). 4.0.1 and 4.0.2 were not published on their own: a site on 4.0.0 gets everything of the two
sections below with this release. On top of them:

1. **Order of collection items:** the query that saves it has a constant text and takes the item numbers as a parameter. The
   numbers were checked before too; the security check of the release does not accept a query put together from a form.
2. **Tests:** two smoke checks no longer depend on how fast the work after a response runs.

## 4.0.2 – building and moving sites: classes keep their states, a move carries the cookie bar, opening hours in the site's language (released as part of 4.0.3)

**Database 147** (no migration). **MCP:** tools and parameters unchanged; `list_classes` can return `css` by state inside
`style`, and `save_classes` and `build_from_html` report less as left out.

1. **Hover, pressed, tablet and phone states of a shared class keep CSS the builder has no field for** (`filter`, `float`,
   `clip-path`, an overridden colour token). Safe declarations stay and travel with the draft look, its versions, page
   packages, the site export and fleet kits; what is not allowed is named. In the builder, Custom CSS of a class belongs to
   the state being edited. A `transform` in one state replaces the zoom or offset of another.
2. **Custom CSS is checked more strictly:** an unclosed bracket or quote in the CSS of a class or an element no longer breaks
   the styles after it, also on pages saved earlier. A change that does not fit in the draft look is refused with an
   explanation.
3. **A site move carries the cookie bar and the accessibility toolbar**, the consent log settings and how long it is kept. The
   import's last screen lists what it did not carry and where to set it. Analytics IDs and tracking codes stay out on
   purpose, so a copy never measures into the account of the live site; accounts, passwords and keys are never exported.
4. **Opening hours in the site's own language.** On a site whose default language is Slovak, German, Polish or Hungarian its
   day names and its word for closed are understood. German "So" is now Sunday (was read as Saturday) and Slovak "Št"
   Thursday (was Wednesday) in the structured data, in open now, in bookings and on Google Business. Hours that cannot be
   read are named in Business details and no longer clear the hours on Google.
5. **Images:** a transparent WebP has no coloured box behind it; images in news cards, the timeline, hotspots, before and
   after and previous/next item load in a size that fits the screen.
6. **The News element** on the page of a news item leaves out the item being read.

Going back to 4.0.0: a class works there without the declarations of point 1 and loses them when it is saved; opening hours
with Slovak, German, Polish or Hungarian day names have to be written with English or Czech ones before the rollback.

## 4.0.1 – nothing gets lost silently, and shorter daily work in the administration (released as part of 4.0.3)

**Database 147** (no migration). **MCP:** tools and parameters unchanged; saving and publishing a build can report two more
findings about a form's recipients, and the values of `get_stats` and `get_monthly_report` leave spam out.

**Nothing gets lost silently**

1. **An attachment the server cannot store no longer costs the enquiry.** When the folder for attachments was not writable (typically after
   a move to another server), the visitor got an error and the whole enquiry was lost. It is now saved and e-mailed, names
   the file that could not be stored, and the problem is in the error log and among the events.
2. **A form that notifies nobody says so.** An invalid notification address is reported on save, in the check before
   publishing, over MCP and in the site audit.
3. **Mail that did not leave is visible.** System status → Mail delivery turns to a warning when messages of the last 7 days
   could not be sent, with their number and the mail server's last answer.
4. **Spam is not an enquiry.** Enquiries marked as spam no longer count in Statistics, in the monthly report or towards an
   event's capacity. Stored monthly reports keep their numbers; a report built again may show a lower one.

**Daily work**

5. **Readable lists.** Pages, News and collection items keep the name column wide enough and wrap the row actions instead of
   cutting them off; the list of pages no longer loads the content of every page.
6. **Collections:** type the order right in the list and save it with one button; the item form has Save and add another,
   Save and continue and View on site.
7. **Quick search (Ctrl/⌘ K)** finds sections by the words people use – footer, favicon, trash, phone, photos – in every
   language of the administration.
8. **Menu editor** asks before leaving with unsaved changes.
9. **Dashboard:** Recently edited lists collection items too, and a page made in the builder opens in the builder.
10. **Browser tabs** name the open record and the site.
11. **Media:** a file without a name shows its file name; the text editor's buttons are large enough for a finger.
12. **Phone:** the builder's "needs a larger screen" notice links to the settings and the page instead of sending people
    back to itself.

## 4.0.0 – the first stable release of Kaleta 4 (6 December 2026)

Kaleta 4.0 is 4.0.0-beta.1 (below) with the findings of a security and upgrade review and safer updates. **It installs only
over 3.61**, started by an administrator after a backup – never by itself. The minimum stays **PHP 8.3**. **Database 147**
(migrations 0146 and 0147). **MCP:** no changes for clients; the fleet tools can answer one more state, `major`.

1. **Pre-releases stay with those who test them.** A site on a final version is no longer offered or automatically given a
   pre-release of its own line; a site on a beta still gets the next beta and the final release. The offer of a new major
   version says when it is a pre-release.
2. **A fleet with 3.x and 4.x sites.** The console shows sites on the older major version as "Waits for the major update":
   it does not allow them a version they cannot install, and they no longer hold back the rollout to the others. Update the
   console to 4.0 first.
3. **The Stable channel says what is going on.** A site on Stable whose major version has no stable release yet is told so,
   in the administrator's language, and pointed to Latest, instead of "the update source is not reachable".
4. **A site built by loading a Kaleta backup with another tool** (phpMyAdmin, the mysql client) may lack the table of
   withdrawn consents and erasures, which no backup holds. Migration 0147 creates it where it is missing; without it an
   unsubscription or an erasure failed on 4.0.0-beta.1.
5. **Publishing:** every 4.x release carries the signed manifest of the 3.x line, attached by CI and checked byte for byte;
   the release tool refuses a damaged, old or different one, and a pre-release cannot be marked as a security release. The
   channel check treats a missing 4.x manifest as an error and runs right after a release is published.
6. **Documentation:** the release policy, the roadmap and both guides describe the move from 3.61 to 4.0; the Czech guide
   says, as the English one, that a restore keeps the new signing key.

## 4.0.0-beta.1 – the structural cut: 3.x migrations folded into the schema, the update floor at 3.61, export format 3, signature v2 required, the legacy bridge removed (5 December 2026)

The first pre-release of Kaleta 4.0 (docs/ROADMAP.md, "Path to 4.0"). It removes what 3.x kept only for older releases;
a site keeps its addresses, its content and its Claude connections. **Database 146** (migration 0146).
**MCP:** no changes for clients – tool names, parameters, Czech aliases, output keys, OAuth connections and personal
tokens stay as they are.

1. **Update from 3.61 only.** Install the newest 3.x (3.61) first and let it finish updating the database, then 4.0.
   The migrations 0001–0145 are gone: `schema.sql` is the starting point (`Migration::BASELINE = 145`). A database
   older than that, or one with a 3.x data migration or check of imported content still unfinished, is refused: the
   site answers 503 (the update's own home-page check still gets 200), the administration shows one page saying what
   to do, and MCP answers with an error – nothing is migrated or changed. A 4.0 offer reaches a site only from 3.61,
   as before.
2. **Older backups are refused.** A backup from a database below 4.0's starting point is not restored – restore it in
   Kaleta 3.61, then update to 4.0. Nothing is touched. The same holds for a 3.61 backup made while 3.x was still
   finishing work on the site (a data migration or the check of imported content).
3. **Exports of Kaleta 1.x are refused.** An export without a format version (Kaleta 1.0–1.7) or from 1.8/1.9 is
   refused with the advice to import it into 3.x and export it again. Exports of 2.0–3.61 import as before; a 2.x–3.1
   export that names no Bookings feature now imports with Bookings switched off (the data is kept); the import says to
   switch Bookings on in Extensions.
4. **Export format 3 by default.** The header and the table keys are English (`format_version`, `pages`, `news` …) and
   the header carries the site's time zone; column names stay as in the database. Format 2 is still read, and still
   written on request. Kaleta 3.61 refuses a 4.0 export as "from a newer version".
5. **Every update manifest needs signature v2 and a valid `min_php`.** A manifest signed with v1 alone, or without
   `min_php`, is refused as not signed or not valid; `tools/check-channel.php` reports it. `tools/release.php` needs
   `--major` for a pre-release of a major too, and the legacy copies in a 4.x package come only from the final 3.x.
6. **The bridge for English table names is removed.** No release ever renamed a database: `{news}` and `{novinky}` both
   name `ka_novinky`, and a restore no longer looks for twin tables. `Names::physical` stays until 4.1 for the 3.61
   update request.
7. **What admins see:** Settings → General saves only its own tab (an old page that still sends the combined form
   saves nothing else); a shorter retention is set only through its confirmation; the old fields that set retention in
   Enquiries, Quotes, Applications and Whistleblowing are gone. Job enquiries no longer wait to move to Applications
   and private files from before 3.46 are sealed by the daily clean-up – both finished under 3.x.
8. **Removed for developers:** the 1.x Modal conversion (`Builder\ModalConversion`), `Core\ImportRecheck`, resumable data
   migrations (a 4.x data migration finishes in one run), the mirror constants `Settings::PER_LANGUAGE`/`LAZY`,
   `Vault::SECRET_SETTINGS` and `SiteExport::SETTINGS` (use `Settings::keysWith()`), the forwarders `Front\Stats::isOn`/
   `enabled`/`isBot` (use `Core\StatsGate`), `Media::uploadedFiles` and `InternalFiles::uploadsOf`, the builder's Czech
   POST field fallbacks and `Retention::saveOrHold`. `OldSettingsKeys::adopt()` and the old after-response entry points
   stay until 4.1, because the 3.61 update request calls them.
9. **Database:** migration 0146 deletes the settings and the job row left by the 3.x migrations. The update stays
   additive: the unused relay columns of `ka_fleet_sites` go in 4.1 (its first migration), because 3.61 code put back
   by a failed update probe still reads them.
10. **Tests:** `tools/test-migrations.sh` starts at v3.61.0 and also checks that the database of 3.60 is refused;
    `tools/test-update.sh` runs the 3.61 → 4.0 major update (Claude connections, unsubscribe links, system paths and the
    sitemap the same before and after) and, with `REFUSAL=1`, that 3.15, 3.31 and 3.60 are sent to 3.61 first.

## 3.61.0 – the final 3.x: unused dictionary entries gone, one page trash, one after-response queue, the older site identity folded into the design system, and the 3.x line frozen (3 December 2026)

The last 3.x release and the third towards Kaleta 4.0 (docs/ROADMAP.md, "Path to 4.0"). **Kaleta 4.0 installs only over
3.61** with a fully updated database; after it the 3.x line gets security and update fixes only, never a migration.
**Database 145** (data migration 0145). **MCP:** no changes for clients (`mcp-tools.json`, `mcp-aliases.json` and
`mcp-prompts.json` unchanged; the internal record `mcp-definitions.json` is retired).

1. **Dictionaries without unused entries.** About 15,000 dictionary lines that no code shows any more are removed from
   every language (web, admin, installer and the admin scripts) – for example English web texts 854 → 84 entries, admin
   2,453 → 231. A new test fails when a dictionary entry is used nowhere and is not on its short list of texts built at
   run time (date words, month and day names, "Úvod").
2. **The older site identity is part of the design system.** The settings `brand_accent`, `brand_heading_font` and
   `brand_text_font` (and their 1.4 names), read until now as a fallback where the design system had no value of its
   own, are written into the design system and deleted (migration 0145). A test computes the tokens before and after
   and they are identical; an older export that still carries them imports into the design system.
3. **One page trash.** Moving a page to the trash, restoring it and emptying the trash go through one place
   (`Core\PageTrash`) from the page screen, the bulk action, MCP `trash_page` / `restore_from_trash` and the daily
   clean-up – the bulk action now also leaves a page that is already in the trash alone.
4. **Claude's sections follow the Claude connection.** With the Claude connection switched off in Features, Requests,
   Notebook and Schedules are hidden like every other switched-off feature (MCP refuses all calls then anyway); the
   request form on the blueprint screen, the Notebook row of the site audit and the requests in the fleet heartbeat
   follow.
5. **Settings screens take only their own actions.** Business details, System status, Claude settings and Features share
   one settings form (`Admin\SettingsForm`) instead of inheriting all 52 actions of Settings.
6. **One after-response queue.** Webhooks, mail, contacts, quotes and the background work of the admin run after the
   answer through `Core\AfterResponse`: the answer goes out first where the server can, each job runs on its own, a
   failing job is logged and the next one runs, and nothing a job prints is appended to the answer already sent. The
   old entry points stay until 4.1, because an older release calls them during an update.
7. **Code moved without a change of behaviour:** the job-application-form analysis is in `Builder\ApplicationForms`
   (security code, moved line by line); form processing (`Front\Forms::process`) is split into named steps; the system
   pages (comparison, testimonials, whistleblowing, a locked page, collection pages) share one helper and their frame
   and comparison styles moved into `web.css`.
8. **The 3.x line is frozen.** `tools/check-migrations.php` refuses a new migration in any 3.x release after 3.61.0;
   docs/RELEASING.md says how the `3.x` maintenance branch is made after 4.0.0.
9. **Tests:** 154 shared smoke helpers live once in `tools/tests/smoke/lib.sh` (57 groups of identical copies merged);
   the retired MCP definitions record and its test are gone; the update test knows that Claude's sections are hidden
   while the Claude connection is off.

## 3.60.0 – mechanical clean-up: 123 forwarders gone, MCP tables slimmed, settings rules in Core, one CSV export, and a 4.0 offer that waits for unfinished work (2 December 2026)

The second release towards Kaleta 4.0 (docs/ROADMAP.md, "Path to 4.0"). It moves and deletes code without changing what a
site shows or what Claude gets over MCP: the render comparison against 3.59.0 and the recorded MCP answers are the
gates. **Database 144** – no new migration. **MCP:** no changes for clients
(`mcp-tools.json`, `mcp-aliases.json` and `mcp-prompts.json` unchanged; only the internal record of the Czech
definitions, `mcp-definitions.json`, is recorded again).

1. **A 4.0 offer waits for unfinished work.** `Updater::majorBlocker` and the install of a major version refuse while
   anything on the site is half-done: the database behind the files, data migrations still running, the check of
   imported content, job applications still moving, private files from before 3.46 still being sealed, any import in
   progress (WordPress, website, Kaleta, and the Ghost, Blogger and other importers – an import untouched for 14 days
   is abandoned and no longer counts, and the daily clean-up now deletes the abandoned states of the Ghost, Blogger and
   other importers too, never their exports), a running restore, saved dates
   still being converted to a new time zone, or a newsletter still sending (or paused with recipients left). Each
   reason is one sentence saying what to finish; Settings → Backups shows it and hides the button, and no backup is
   made for a refused major update. A check that cannot run counts as a reason, never as an error. Regular
   3.x updates are not affected.
2. **A rolled-back update leaves no `.htaccess.kaleta-nova`.** The copy placed next to a customised `.htaccess` and an
   older waiting copy go through the set-aside folder like every other file; a rollback deletes the one this update
   made and puts back the one that was there.
3. **123 forwarders removed.** Callers now call the class that does the work: 89 one-line static methods and 34 alias
   constants are gone (Applications 51 + 19, Quotes 15 + 8, Mailing 6 + 2, the 3.49–3.50.1 forwarders on the Pages,
   Enquiries and Redirects admin modules, and a few more). A wrapper stays only where it adds meaning, is called by an
   older update request, or is part of the add-on contract: `Quotes::afterResponse` stays until 4.1, because the
   index.php of 3.42–3.59 calls it after the response – also when the cron job "updates" has just installed the new
   files in that request (a test now pins what index.php calls after the response, like admin.php).
4. **MCP tables slimmed.** `Tools::ORDER` is the published order; 137 rows of `Translator::TOOLS` that only repeated a
   name are gone (a row now exists only for a Czech alias or a parameter map); about 31 kB of Czech tool and parameter
   descriptions that were never sent are removed; the self-mapping settings table is gone and the site parts have one
   map; 16 helpers moved from `Tools.php` into the one handler that uses them. Test 5600 rebuilds the 19 recorded MCP
   answers from the server code without a database and compares them byte for byte.
5. **Settings rules in Core.** Value checks (`verifyValue`, `checkable`, `sanitize`, the switch values, the privacy
   policy page) are in `Core\SettingsRules`, so MCP, the importers and the fleet console no longer reach into an admin
   module; the opening-hours parser moved to `Core\Hours`.
6. **One CSV export.** `Core\Csv::build` and `Response::csv` replace six hand-written exports (enquiries, subscribers,
   customers, notice log, prices, fleet inventory); every export now sends `no-store` and `nosniff`. Uploaded file
   lists are read by one helper, `Request::fileList`.
7. **Tests and CI:** 8 test jobs instead of 13 (smoke on PHP 8.3, 8.4 and 8.5; English, demo, browser and Lighthouse
   on 8.4; browser also on 8.3), PHPStan level 8 folded into the PHPStan job, one migration-guard run on CI (a local
   `tools/test-migrations.sh` still runs it before a release), and one data-driven dictionary-completeness check over
   every language instead of six files.

## 3.59.0 – safety nets before the clean-up: a render comparison, the Czech MCP names on record, every unit test on its own, updates guarded on both sides (1 December 2026)

The first of the releases towards Kaleta 4.0 and its clean-up (docs/ROADMAP.md, "Path to 4.0"). It changes almost nothing for
visitors and editors: it builds the checks that let the next releases delete and move code without changing what a site
shows, what Claude gets over MCP or what an update does. **Database 144** – no new migration. **MCP:** no changes
(`tools/contracts.php`: unchanged; the new alias record is a contract, not a change). **New requirement:** the PHP
extension `dom`.

1. **Render comparison as the gate of every clean-up release.** `php tools/render-golden.php --against vX.Y.Z` clones the
   previous release, records how it renders every library section and every page, news item and collection item of the
   starter sites, renders the current tree the same way and lists every difference; it must answer "Identical". The manual
   workflow "Render comparison" runs it on GitHub without secrets. docs/RELEASING.md makes it a step of every clean-up
   release, together with the byte-for-byte comparison of the recorded MCP answers (`tools/contracts/mcp-record`), now the
   official MCP gate.
2. **The Czech MCP names on record.** `tools/contracts/mcp-aliases.json` lists every Czech tool name that connections from
   before 1.1 may still call, the English tool it maps to and the parameter names. `php tools/contracts.php` and the unit
   tests report a broken contract when an alias disappears, points elsewhere or loses a parameter. No MCP answer changes.
3. **Updates guarded on both sides.**
   - A test pins every method the update request of an older release calls after copying the new files
     (`Migration::apply`, `OldSettingsKeys::adopt`, `Names::physical`, `Events::record`, `Mail::send`, the after-response
     calls of admin.php): they must keep existing with signatures the old calls fit – what the last 3.x needs to install 4.0.
   - The 3.58.1 check now also covers `Settings` and every class an older update request has already loaded: a data
     migration uses only the `Db` and `Settings` methods of 3.0.0 and reaches anything newer only behind a guard.
   - `FAIL_MIGRATION=1 tools/test-update.sh` plays an update whose migration fails: the site stays on its old version with
     identical files and database, and the administrator reads "Nothing has changed on the site."
   - A refused update source is no longer reported as a failed rollback (it shared error code 3912; it is 3914 now), and
     every update error code is distinct.
4. **The PHP extension `dom` is required.** Kaleta's HTML handling has always needed it, on PHP 8.3 and 8.4 alike; the
   installer refuses to install without it, System status lists it with its purpose, and a site on 3.57 or later without
   it is not offered the release (older releases do not read the extension list; their HTML handling already needed
   `dom`).
5. **Dead code removed:** `AskClaude::lastCall`, `RestoreLedger::reapply`, `SiteSearch::resultSnippet`, `View::exists`,
   18 admin icons nothing drew, `tools/split-tests.php` and `tools/bench-search.php`. None was in the add-on contract and
   no update request calls one. The page frame no longer receives the unused list of menu pages, which saves one query on
   every uncached page. Test 5540 keeps it all gone.
6. **Every unit test file stands on its own.** About 70 files read some 90 variables an earlier file had set; the shared
   fixtures are now named functions in `tools/tests/unit/fixtures.php` (the admin–MCP parity map is
   `unit_admin_parity()`), a filtered run runs exactly the files it selects, and the quiet replay is gone. Test 5550 fails
   when a file reads a variable it never sets.
7. **Faster, steadier test runs.** The smoke test no longer sleeps before its 25 form submissions to pass the anti-spam
   minimum; it signs the form time a minute in the past with the test site's key (about 1.5 minutes less per run; the
   product's spam protection is unchanged). The check that migration 0089 empties an old Arabic news index no longer
   fails at random: the background search-index job could refill the row before the test read it, so the check now holds
   the background jobs. Arabic search was correct all along. The release workflow no longer runs the tests a second time:
   it waits for Kontrola on the tagged commit and makes the draft only when that passed.
8. **Roadmap.** The business features (CRM, quotes, bookings, job applications, newsletter, whistleblowing) stay built-in
   extensions that can be switched off; none moves to add-ons. The English table renames are cancelled for good and every
   document that still promised them is corrected. 4.0 will install only over the final 3.x release (3.61); a site on an
   older 3.x first updates to it – 3.58.1 showed that path works from as far back as 3.12.1.

## 3.58.1 – sites on 3.12–3.39 can update again: data migrations use only what an older update request has (1 December 2026)

An update runs the new version's migrations inside the update request of the release it starts from, with that release's
`Core\Db` already loaded. Migration `0106-addresses-per-language` (3.19) called `Db::tableName()`, which came in 3.15, so
every site on 3.12–3.14 failed to update ("Call to undefined method Kaleta\Core\Db::tableName()") and its files were
returned. Migrations 0073, 0120, 0134, 0135 and 0139 called `Db::rethrowUnlessMissing()` (3.40) in their catch blocks, which
broke an update from 3.39 or older whenever such a table was missing. **Database 144** – no new migration, no structure change.
**MCP:** no changes (`tools/contracts.php`: unchanged).

1. **0106** takes the physical table name from `Db::sql()` (in every 3.x release) instead of `Db::tableName()`.
2. **0073, 0120, 0134, 0135, 0139** check a missing table or column themselves (MySQL and MariaDB 1146 / 1054, SQLSTATE
   42S02 / 42S22) instead of calling `Db::rethrowUnlessMissing()`.
3. **Test 5492:** a data migration may call only the methods of the `Db` of 3.0.0. `tools/test-update.sh FROM=v3.12.1`
   updates a 3.12.1 site to this release and checks it.

## 3.58.0 – images and building convenience: backgrounds follow the focal point, decorative images, a formatting bar on the canvas (30 November 2026)

Pictures sit where the editor wants them, and building a site needs fewer workarounds. **Database 144** – no migration.
**MCP:** additive only – `update_media` takes `focal_point` and `list_media` returns it when set; `save_collection_items`
takes `categories` per item; the builder vocabulary gains `background_size`, `background_position` (`pattern`,
`focal_point`), `text_decoration`, `decorative`, `link_style` (`subtle`, `text_colour`), `class_field` and
`class_by_value`. Contracts re-recorded: the definitions of `update_media` and `save_collection_items`, the content of
Image (`dekorativni`), Text (`odkazy`) and Collection list (`trida_pole`, `tridy_hodnot`).

**What an existing site will notice: the focal point now moves existing backgrounds.** A builder background image whose
style sets no position used to be centred; it now takes the focal point marked for that image in Media (an image without
a focal point stays centred, byte for byte as before). A hero whose photo has a focal point shifts towards it – intended,
so the subject stays in view on a phone. Choose a position in Style → Background to place it otherwise.

1. **Background size and position (A).** Style → Background has **Background size** (fill the area – the default, whole
   image, original size, repeat as a pattern) and **Background position** (focal point, centre, the four sides and corners),
   per device (`Style::PROPERTIES` `velikost_pozadi`, `poloha_pozadi`). Unset or "focal point" = the image's focal point
   (`Context::focalPoint`: only the site's own media, a `-1200`/`-nahled` variant counts as its original, one query per
   image and request, the value re-checked as `x% y%`; an https image has none), else the centre; a smaller screen that
   sets only "focal point" uses the base image's. Library classes and pages without focal points render as before
   (render-golden: no rendered page changed). `<style>` in `build_from_html` maps `background-size` and
   `background-position` to them.
2. **Focal point over Claude (A).** `update_media` sets an image's focal point (`"30% 40%"`, `""` = the centre; refused
   for an SVG or a file, or outside 0–100) – the parity gap with Media's detail closes; `list_media` shows it. Media's
   detail says the focal point also places backgrounds.
3. **Decorative image (A).** Image has **Decorative image**: the site writes `alt=""` whatever alt holds, the description
   field hides, the check before publishing (PHP and the editor's mirror) no longer asks for a description – but a
   decorative image that is a link is a finding (a link needs a name). Picking a file from Media no longer fills alt into
   a decorative image. Converted and imported HTML never sets it, `alt=""` included (owner decision).
4. **A formatting bar on the canvas (B).** While a heading, text or quote is edited on the canvas, a selection shows a bar:
   bold, italic, link and remove formatting, and on a heading the highlight (`<mark>`, the accent colour) – no lists or
   subheadings (owner decision). Ctrl/⌘+B, I, K; Escape closes the bar, then the edit. The link uses the editor's own
   dialog (`window.kaletaOdkazDialog`, page search and the same `unsafeUrl` check); the canvas edit holds while it is
   open. Bold and the highlight on a heading wrap the selection through the DOM, so a link or italics inside it stay. What the bar inserts is cleaned by the server's sanitizer like typed text. A button stays plain text.
5. **The panel editor in the builder's font (B).** A rich-text field in the builder's panel reads in Bricolage at 14 px;
   the news, menu and collection editors keep their serif.
6. **Categories in save_collection_items (C5).** Each item may carry `categories` (slugs in its language, a list or a
   comma text): sent = replaces, `[]` = removes all (so does `{}` – the MCP message is decoded into arrays, the description
   says so), left out = kept; a slug sent twice counts once. A slug that is no category of the collection – a number
   included – comes back in `unknown_categories`; `dry_run` says it all and saves nothing.
7. **Class states from `<style>` (C2).** `text-decoration` is a style property (**Underline**, also in hover), `position`
   has `static`, and a `var(--ka-…)` becomes a token only as a whole value or a whole space-separated part of a shorthand
   outside parentheses – `width: calc(100% - var(--ka-mezera-l) - 2rem)` used to be stored as the invalid
   `calc(100% - l - 2rem)`; inside `calc()`, `min()`, `max()` or `clamp()` the var stays, spaces or not. Builds stored that
   way stay as they are.
8. **A site class gives the layout (C4).** `build_from_html` leaves out an element's untouched default style (a
   container's flex column) when it carries a class the site already styles (the draft look included), and says so once;
   an element style the HTML set stays.
9. **Links in a text (C3).** Text **Links in the text**: as the site, without underline (underlined on hover), or in the
   text colour, underlined – a wrapper class with two zero-weight rules in the builder layer, added only to a page that
   uses them.
10. **A row's class by a field (C1).** Collection list **Class of a row by a field** with `value = class` lines (at most
    20, user classes only – the sanitizer reports the rest): a card whose field has exactly that value gets the class on
    the template's top elements; only a class the site has is used and its CSS is on the page; the field's value never
    reaches an attribute; the editor's sample card gets none.

Tests: units 5420, 5422, 5430, 5432, 5434, 5436, 5490; smoke 5424, 5438; browser 0450 (the canvas bar, the panel font in light
and dark, the background position and size, Decorative image and its pre-publish finding).

## 3.57.1 – fixes of the re-audit after 3.57: hidden text stays out of the search, and the listing of the off-site copy resumes (30 November 2026)

The two Low findings of the re-audit after 3.57.0. **Database 144:** one data migration, `0144-hidden-text-out-of-search`
(`.php`), no structure change. **MCP:** no tool, parameter or description changes (`tools/contracts.php`: unchanged);
`search_site` stops finding what the page hides.

1. **Display conditions and the page text (L1).** An element whose display conditions hide it from an anonymous visitor –
   shown only to signed-in people, only with a URL parameter, or only from or until a date – is left out, with everything
   inside it, of the page text (`Core\BuildText::of`, the `text` column that search snippets, llms.txt and the API read)
   and of the search text (`Core\SearchText`, also inside components). `BuildText::hides()` is the one rule. Every date
   window counts, not only a future one: the text is made on publish, not every day. "Only for visitors who are not signed
   in", languages and "filled" stay – an anonymous visitor of the language version sees them. The editor's own views keep
   the hidden text (`Build::asText($build, true)`: draft history, the check before publishing, facts). A publish whose
   only text is hidden writes an empty text instead of keeping the old one. **Pages published before:** migration 0144
   makes the `text` of every page whose published build has such an element again and empties its search text, and the
   search text of pages using a component that holds one; the index job and the search page fill it again. Run by the
   update request of 3.57.0 (whose classes still write the hidden text) it only marks itself unfinished, and the first
   request of 3.57.1 does the work (the 0120 pattern).
2. **Bring back missing files lists in batches (L2).** The listing of the copy no longer runs in the first request without
   a time budget: `OffsiteRestore::listBatch` reads folder by folder (an S3 page counts as one) for the batch's 20 seconds
   and writes each folder read as one line of `storage/zalohy/obnova-souboru-vypis.jsonl` before reading the next; the next
   batch (`data-auto-odeslat`) replays the lines and goes on. A request the time limit kills loses only the folder it was
   reading – and the first batch saves the run before it lists, so **Bring back missing files** clicked again resumes an
   unfinished listing of the same storage instead of starting from zero. A folder below media/ or private/ that cannot be
   read is noted once and marks the run incomplete. While it lists, the page shows the folders read and the files found.
   `RemoteBackup::open()` returns the step as a seventh element (`OffsiteRestore::folderStep` for both FTPS ways, the S3
   page for S3); `walkFolder`, `walk` and the one-go listings of the database copies are unchanged in what they return.

## 3.57.0 – recovery: the off-site copy comes back from Settings → Backups, and an update never needs a PHP extension the server lacks (30 November 2026)

Until 3.57 the off-site copy only went one way: every backup, media file and private file was uploaded, but bringing the
site back meant downloading the copy by hand, uploading it over FTP and copying `media/` – and nothing had ever proved the
copy restorable. 3.57 restores from the copy in the administration and proves it with a drill: a fresh site restores
another site's copy. Updates learn the PHP extensions a release needs, so a host without one keeps the version it runs.
**Database 143** – no migration. **MCP:** no new tools or parameters; `list_events` knows the type `backup.files_restored`
and `get_health` names a release held back by a missing extension as available (`tools/contracts.php`: unchanged,
tools/list byte-identical).

1. **The copy lists and downloads (A1, A2).** The connection to the off-site target (`RemoteBackup::open()`) can download a
   file of the backup folder and list a folder with the sizes – S3 through ListObjectsV2, FTPS through MLSD (cURL, or the
   FTP extension's `ftp_mlsd`). Downloads are bounded (`OffsiteRestore::DOWNLOAD_LIMIT`, 4 GiB; a connection in 30 s, a
   transfer below 1 kB/s for a minute ends) and only names below the backup folder are read (no `..`, no hidden name, no
   absolute path). The same settings and test seam (`backup_test_url`) as the uploads.
2. **Restore from the off-site copy (A3, `Core\OffsiteRestore`).** Settings → Backups and updates → Off-site backup copies has
   **Show the off-site database copies** (when a target is set): the encrypted database copies of the folder, newest first,
   this site's and other sites' told apart by the site mark in the name (a copy from before 3.46 has none). **Download for
   restore** puts one into `storage/zalohy/` – only a name the listing has, only when the disk has room, and only when the
   file carries the header of an encrypted backup – where it waits as an *uploaded copy* for the existing restore: the
   recovery key, the safety backup, the restore ledger. Nothing new is trusted. Review: a restore of a copy downloaded
   this way keeps today's connection to the storage (`RestoreLedger::OFFSITE_SETTINGS` – Copy to, server, user, sealed
   password, folder, region; marked by `OffsiteRestore::FETCHED`) also onto another site's copy; a restore of a local
   backup puts the backup's back as before. A name with an impossible time (`…-256161-…`) shows no time instead of failing.
3. **Bring back missing files (A4).** After a restore, **Bring back missing files** downloads the media and private files the
   copy has and the site lacks, in batches of 20 seconds that continue by themselves (`data-auto-odeslat`) and resume from
   `storage/zalohy/obnova-souboru.json` (a run not continued for 24 hours is over). A file on the site is never overwritten
   and nothing is deleted (owner decision 2). A media file must be a type an import accepts (`SiteImport::mediaTarget`,
   `contentMatches`; an SVG is cleaned) – a `.php` or a file that is not what its name says stays out; a private file only to
   its private folder, decrypted with the site's recovery key (saved by the restore that used it) and still sealed as on the
   old server. The page ends with the counts – brought back, already there, skipped, failed, waiting for the key, encrypted
   with another key – also as the event `backup.files_restored` and in the change log. Review: only files the restored
   database still uses come back (`OffsiteRestore::referencedFiles` – the media of `ka_media` with their `Images::variants`,
   the files the applications, enquiries, internal files, whistleblowing cases and requests list) and never a private file
   the copy's manifest lists as deleted here (`deletedPrivate`, `smazano`/`nesmazano`) – otherwise an erased person's CV
   would come back and the off-site deletion of it would be cancelled; they are counted as *left out* (`unused`). A list
   sealed under another `vault_key` names no file (the note says to put the old line in and run it again). A download
   stops at the size the listing gave, the disk must have room for each file, `.fetch-*.part` leftovers are swept with
   the other leftovers, and a listing cut at `SCAN_LIMIT` (or below the depth limit, or an S3 listing with pages left)
   ends as a warning (`incomplete`, the event a warning).
4. **A new server (A5, owner decision 1).** Install an empty Kaleta, sign in, enter the storage settings and the recovery key,
   then steps 2 and 3. No page reachable without signing in accepts the storage's credentials or the key (the actions
   answer 400 without a session); listing, downloading and starting the files need the recent proof of the administrator,
   only the next batch of a started run does not. No command-line restore script.
5. **The drill (B1).** Smoke 5300: the suite's site uploads its database, a media file and a private file to a fake S3; a
   freshly installed second site lists the copy as another site's, downloads it, refuses a wrong key, restores with the
   right one and brings back the files byte for byte – never over its own file, never a PHP file, a false PNG or a file
   encrypted with another key; a second run changes nothing. FTPS has no fake server: its listing is covered by unit 5310.
6. **PHP extensions (B2, B3).** `KALETA_REQUIRED_EXTENSIONS` (pdo_mysql, mbstring, sodium) and `KALETA_RECOMMENDED_EXTENSIONS`
   (gd, fileinfo, curl, zip, exif, intl) in the bootstrap are the one list of the installer, System status and the updater
   (`Core\PhpExtensions`). `tools/release.php` signs both into the manifest as `rozsireni` under a new signature v3
   (`podpis3`; v2 is unchanged, so 3.56 and older verify as before and ignore the field). A release that needs a missing
   required extension is not offered (`Updater::choose` → `vyzaduje_rozsireni`; Backups and updates and System status name
   the extension), and `install()` re-checks the manifest and the package's own constant before a file is written. A list
   changed after signing refuses the manifest; one without v3 states no extensions. Review: a field this version cannot
   read (a key or a name a later release may add) is dropped with its v3 instead of refusing the manifest, and a manifest
   read under v1 ignores a v3; `tools/check-channel.php` requires a valid `podpis3` on every manifest from 3.57.0 on. System status lists the extensions from
   the constants (a new row for zip; gd stays red as before) and adds a row for the offered version: what it needs or will
   run without. The installed 3.56 updater ignores the field, so this protects updates from 3.57 on.

Not done: no CI job with fileinfo off or `pcre.jit=0` (owner decision 3); no command-line restore; restoring another site's
copy onto a site with content keeps today's warnings and nothing more.

## 3.56.0 – collection pages without holes: "show only when filled", no list of everything on an item page, no-break spaces kept, the sanitizers say what they dropped, System status names a list filter nothing can fill (29 November 2026)

Until 3.56 an item page printed "Phone:" over an empty phone, a related list filtered by an empty field listed the whole
collection, every save turned `v&nbsp;Praze` into two words that could part at a line end, and a build save dropped a
misspelt key without a word. 3.56 gives the builder one display condition for "a field is filled", lets the generated item
template use it, makes an empty `{{field}}` filter list nothing on an item page, keeps a deliberate no-break space, makes
the build and class saves report what the cleaning left out, and names a list filter nothing can fill in System status and
in every build save. **Database 143** – no migration; one internal settings key (`list_filters_watch`, lazy, not in a form,
MCP or the export). **MCP:** no new tools or parameters; the build saves and `save_classes` gain the output keys `dropped`
and `dropped_more`, the builder schema gains the condition `filled`, `check` gains four findings and `get_health` one
conditional row (`tools/contracts.php`: unchanged, tools/list byte-identical).

1. **Show only when filled (A1, A4).** Advanced → Display conditions of an element in an item template or inside a
   Collection list offers **Show only when filled (any of the checked fields)**: one box per field of the collection the
   element receives (the nearest list, else the item template) plus Name; inside a list of categories the boxes are the
   category's (Name, description, image, parent category and its page). Stored as `podminky.vyplneno` – a list of 1–5
   field keys (a bare string, a bad key or more than five is refused); met when at least one is filled (`0` is filled, a
   field holding only no-break spaces is not, an unknown key is not). Checked before the sign-in condition. The page stays
   in the page cache. On the canvas the element stays visible; without an item (an ordinary page, a site part, a pop-up)
   it is never shown, so it never prints a bare `{{field}}`. Inside a component it reads the component's properties; on a
   category page the category. A key set over MCP that the editor does not list (`url`, a derived key) stays as an extra
   checked box. MCP: `"conditions": {"filled": ["phone", "email"]}`; the yes/no mapping of `Vocabulary::conditions()` now
   applies to `signed_in` only (a URL parameter named `yes` is no longer stored as `ano`). An application form under the
   condition counts as hidden for the publish guard and the hourly watch, as under any other condition.
2. **The generated item template (A5).** A collection without its own Detail template – Team included – gets the condition
   on its "Label: value" lines and its longer-text blocks: an item with an empty field shows no label over nothing and no
   empty text block. An item with every field filled renders as before. This is the one change a site that edited nothing
   sees.
3. **An empty `{{field}}` filter lists nothing on an item page (A2, owner decision).** A Collection list placed directly
   in the template of the item shown, whose fixed filter takes `{{field}}` from that item, shows its "Text when the
   collection has no items" (or nothing) when the field is empty or not a field, instead of the whole collection. Unchanged:
   lists with filter buttons for visitors, a list in a row of another list, in a component, on a category page and on an
   ordinary page, and a plainly empty filter value. The label of the filter value says so.
4. **Filter on the name and the address (A3).** The fixed filter field `nazev` filters by the item's name and `seo` by its
   address (they are columns, so such a filter matched nothing before); custom fields as before.
5. **No-break spaces (B).** A no-break space between two words – `v&nbsp;Praze`, `10&nbsp;kg`, also next to an inline tag
   (`v&nbsp;<strong>Praze</strong>`) or a span Word or WordPress unwrapped – survives the builder's HTML and inline fields,
   collection HTML fields, category descriptions, page text, the Claude connection and the WordPress import
   (`WpContent::noBreakSpaces`). In the admin text editor and on the builder's canvas a text that was not typed or pasted
   into keeps its no-break spaces; in a text that was, every one becomes a space, as before 3.56 – browsers leave them
   wherever a space is typed past bold, a link or a block edge or before a paste, and no rule told those apart reliably
   (`tidy()` of `image/editor.js`, review 2). On the server, one next to whitespace, in a run, at the
   start or end of a block, beside `<br>` or an image, inside `<pre>` and every one of a block pasted from Word (five or
   more and more than its spaces) becomes a space; attribute values as before. Stored as `&nbsp;`; a second save changes
   nothing. Search, `llms.txt`, descriptions and the newsletter's text part read it as a space – a search for "v Praze"
   finds `v&nbsp;Praze`. Texts saved before 3.56 have already lost theirs.
6. **What the sanitizer dropped (C1, C1b).** `save_build`, `edit_build`, `build_from_html`, `insert_section`,
   `restore_build_version` and `save_classes` answer with `dropped` when the cleaning left something out – one entry per
   thing: `unknown_key` (a key an element or a condition does not have – the commonest silent loss, a misspelt English
   key), `declaration` (a custom CSS declaration not allowed; for a class with its `state`), `cut` (a text or list
   shortened, `sent→kept`), `replaced` (an invalid tag or option, the value sent) and `html_tags` (the tag names an HTML
   field lost; expected renames such as `h1` → `h2` are not listed). Each names the element's `id` in the saved build and
   the `path` the `errors` map uses, the field in English (`content.subtitle`, `conditions.x`, `tag`, `css`); at most 50,
   `dropped_more` counts the rest; values cut to 80 characters, odd key names shown as `(invalid name)`, the key marked
   untrusted. A clean save has no such key, and every key a save returned on 3.55 is unchanged (`errors` byte-identical).
   `Build::sanitize` returns `[$build, $errors, $dropped]`.
7. **The migration report (C2).** The news list, a news category or tag list (the tag page is new – it ended as missing)
   and a home without a home page take their form from the published wrapper of the news list, so an old blog index with a
   sign-up form is no longer an error when the wrapper has the form; such a list never gets `fewer_images`. A news item
   counts the images of its text, its lead image and the images of the news item wrapper. `form_missing` stays off for
   news items (an old post's comment form is not moved).
8. **Known limits of a move (C3).** The `migrate_site` prompt ends section 9 with one block: what is not moved, what
   changes on the way in (the fixed tag list, no inline styles or classes, `h1` → `h2`, 500 / 5,000 characters in
   collection texts; the imports do not report what the conversion left out – read `dropped` after a build or class
   save), what the report does not compare, and which key means what (`dropped`, `errors`, `notes`). The plugin's
   migrate-from-wordpress skill is regenerated from it.
9. **A list filter nothing can fill (D, owner decision: together with change 3).** `Builder\ListFilters::unfillable()`
   judges every item list with a `{{key}}` filter and no visitor buttons: where no item will ever be (a page, a site part, a
   pop-up) it lists everything; in an item template, a category template or a component a key the place does not have.
   A correct filter is never reported. Every MCP build save returns it in `check`, with three more findings: a filter field
   the listed collection does not have, and a "filled" key the place has no (it would never show); the site audit reports
   them for pages. **System status** shows a conditional amber row "Collection list filters" with the places and links to
   their builders; `/status.json`, the fleet heartbeat and the monthly report give the count only. The scan reads only
   the published builds whose filter value holds `{{`, one at a time, and is stored: System status refreshes it on every
   visit, `get_health` when it is over a minute old, `/status.json` and the heartbeat at most once an hour; every build
   publish (not a collection item's save) marks it stale, so the next of them scans again (`Core\Health` reads only the
   stored result; the monthly report, which cannot scan, leaves the row out unless a scan of the last two days is stored
   with nothing published since). A site part is named in the language of
   whoever reads the row.
10. **Updating.** Database 143, nothing to migrate. Collections without their own item template hide the lines of empty
    fields at once; a related list filtered by an empty `{{field}}` on an item page now shows its empty text; System
    status may show the new row for a list that has always listed everything. Stored builds are not changed.
11. **Tests.** Render comparison of the section library, the three starter sites with every preset and a default-template
    collection against 3.55.0 (`tools/render-golden.php`, kept outside the repository): only the half-empty and empty item
    pages of default-template collections differ, by deletions only. Units 5200–5260, 5222 (every library section
    stable under sanitize, nothing dropped) and 5290 (the review: dropped names, category boxes, no-break spaces), smoke 5200–5250, browser 0440 (the editor's boxes, the item pages, typing
    in the text editor).
12. **Still open.** A heading or text whose placeholder fills to nothing still prints an empty tag without the condition,
    and a container is not dropped when all its children are hidden – put the condition on the container. A `{{field}}`
    filter still lists everything when the field is empty in a row of another list, in a component, on a category page and
    on an ordinary page. The item templates of ready-made collections (events, products, people…) and templates stored
    before 3.56 keep their labels over empty fields until the condition is added (owner decision; a 3.58 candidate).
    `dropped` does not name regenerated ids, clamped numbers, classes, anchors or attributes over their limits, what the
    HTML sanitizer removed from a value, item data, menus, pop-up rules or the design system; the importers report neither
    `dropped` nor the conversion's notes; `edit_build` and `restore_build_version` may list things the call did not send.
    The migration report does not compare forms on news items, forms and images of collection category pages or the
    language templates of item pages. Outside System status the row comes from the last stored scan – a publish makes
    the next read scan again, a change of a collection's fields or a page hidden or put in the trash waits up to an hour
    (a minute for `get_health`), and the monthly report shows the row only from a scan of the last two days with nothing published since; it does not
    judge lists with visitor buttons or lists inside another list. An older Kaleta drops the `filled` condition from a
    3.56 export or page package without a word. `save_build` still says it returns the cleaned build; it does not.

## 3.55.0 – waiting for the customer: three piles in Enquiries, one choice after a reply, Claude sees the same; a quote duplicated for the next customer (29 November 2026)

Until 3.55 an enquiry answered with "keep it open" looked like one nobody had touched: the customer's move hid among the
team's own. 3.55 gives Enquiries three piles – To do, Waiting for the customer, Resolved – with one gesture that says it
is the customer's move, and a mark that never outlives the open enquiry. A quote can be duplicated for another customer,
priced from that customer's price list. **Database 143** (one migration, 0143 `.sql`: `waiting_since DATETIME NULL` and
its key on `ka_poptavky`; every existing enquiry stays not waiting). **MCP:** no new tools; `list_enquiries` gains the
status value `waiting` and the output key `waiting_since`, `update_enquiry` gains the optional parameter `waiting`,
`my_work` gains the output key `waiting_since` (`tools/contracts.php` additive).

1. **Three piles (A5).** Enquiries has the tabs To do, **Waiting for the customer** (with a count, the longest wait first)
   and Resolved. **To do no longer lists enquiries that wait for the customer** (owner decision). Every count of open
   enquiries stays as it was: the dashboard, "Assigned to me", My work, the team summary, the monthly report and the fleet
   keep counting a waiting enquiry as open. The menu badge shows new enquiries only, so marking a new one takes it off the
   badge, as a reply does. The list, the enquiry and My work show "waiting for the customer since today",
   "… since yesterday" or "… for N days".
2. **One choice after a reply (A2).** The checkbox "Keep the enquiry open" became **After sending**: Resolved (the
   default), Waiting for the customer's answer, or Still open – I will continue; the follow-up task stays right under it.
   The days count from the last reply sent with Waiting. A reply that waits in the mail queue does not mark the enquiry
   (the screen says so). `keep_open=1` without the new field still means "open".
3. **By hand (A2).** For a reply sent from one's own mail program, **Wait for the customer** in the More menu of the
   enquiry; while it waits, a chip beside the state and **Customer answered**, which sends it back to To do. Under the
   choice the screen says once that Kaleta does not read your mailbox. Marking a new enquiry moves it to read, and one
   nobody handles is given to the person who marks it – the rule of a reply.
4. **The mark never lies (A1, A3, A4).** `Core\EnquiryWaiting` is its only owner; every reader requires an open
   enquiry, so a resolved one never shows the mark. The waiting ends with Customer answered, every way of resolving
   (the enquiry, the bulk action, a resolving reply, Claude), moving it back to new, anonymising, sorting as spam, the
   customer's decision on the private link of a quote made from the enquiry (a decision recorded by hand does not end
   it), and a new enquiry from the same address (any letter case; not a job application stored in
   Applications, not `import_enquiries`). That last step runs after the visitor's enquiry is stored and its notification
   queued, inside its own error guard: the form answers as before even when it fails. Reopening an enquiry does not bring
   the mark back. Any later reply sets the mark again by its own After sending choice: a reply sent as Still open, a
   reply by Claude or one that waits in the mail queue ends the waiting, and a reply with Waiting on a resolved enquiry
   reopens it.
5. **Status labels from English keys (A6).** `Enquiries::STATUSES` is `new` / `read` / `resolved`; the screens read the
   same in every language.
6. **Duplicate as a new quote (B).** In More of every quote, a draft too (not an anonymised one): a small page with the
   customer preselected. For the same customer the copy keeps the block with the address, the title, the discounts, the
   VAT mode and, in the same price list, the manual prices. For another customer it takes their block and price list –
   products repriced, no discounts, the default VAT mode, no title; a free line in another currency comes without a
   price. Never copied: the enquiry, the deal, the revision link, the owner, the validity, the number. A product that no
   longer exists is left out, and the draft names every line it dropped or could not price. Only one picker changed: a
   new contact takes their own company, a new company drops a contact of another company (the draft says so). Without
   the Customers section the copy keeps the customer's details as text and the source's price list. The quote's history says "Made as a copy of …".
7. **Claude (MCP).** `list_enquiries status=waiting` (Czech alias `stav=ceka`) returns the waiting enquiries, each with
   `waiting_since`; other rows have no such key. `update_enquiry waiting=true` marks the customer's move (a repeat keeps
   the date; nobody handling it → the connected user, reported as `assignee`), `false` ends it; `changed` gains `waiting`
   only when something about waiting changed, so a resolve of an enquiry that never waited answers as before;
   `status: new` ends the waiting like `resolved`. Refused for a connection limited to drafts, on a resolved or anonymised
   enquiry and with `status: new`; `status: waiting` points to the flag. Every parameter is checked before anything is
   written. `my_work` carries `waiting_since`; `reply_to_enquiry` with `keep_open` hints at the flag. A quote is
   duplicated with `get_quote` and `save_quote`. The work tool set's byte target rises from 53,200 to 53,400 (owner
   decision; the hard budget of 54,000 is unchanged).
8. **Support filter: not built.** It exists as the **Support** kind tab of Enquiries (and `list_enquiries
   category=support`); saved replies sorted by kind wait for a site that asks.
9. **Guide.** Enquiries explains the three piles and how waiting starts and ends; Sales explains Revise and Duplicate, in
   the guide and in the Quotes chapter of the administration.
10. **Updating.** Database 143: 0143 adds the column and its key. Nobody waits after the update – enquiries answered with
    "keep open" before 3.55 stay in To do until marked. To do now leaves out the enquiries you mark as waiting; they are
    in their own tab.
11. **Still open.** Kaleta does not see the customer's e-mail answer: the waiting ends by hand, by resolving, by a new
    enquiry from the same address or by the customer's decision on the quote's link. The older enquiry does not say why it stopped waiting; spam
    from the customer's address, or anyone typing it, ends the waiting too, and a second address of the same customer
    does not. A waiting enquiry marked by hand without a recorded reply still counts in the fleet's "unanswered over
    24 h" (decided at the re-audit). Waiting does not hold an enquiry against its retention period and is not carried to
    Applications, the CSV or the personal data export. A copy for another customer starts without discounts and title,
    and the postal address is typed in the draft. Saved replies are not sorted by kind.

## 3.54.0 – audiences by consent: who a newsletter goes to, the number you confirm, news consent at the form, a results line; the site search on its index only (26 November 2026)

Until 3.54 every newsletter went to every confirmed subscriber, a Czech one to English subscribers too, and the number on
the button could differ from the number queued. 3.54 lets a newsletter go to the subscribers of its language or only to
customers, makes the confirmed number the queued number, lets a form offer news by e-mail with the wording kept as proof,
and shows what a sent newsletter did. The site search drops the 3.52-style path for rows the index has not filled.
**Database 142** (one migration, 0142 `.sql`: `audience`, `audience_filter` and `unsubscribed_count` on `ka_newsletters`,
`consent_text`, `consent_source` and `consent_element` on `ka_odberatele`; every default keeps the behaviour before 3.54).
**MCP:** no new tools; `draft_newsletter` gains `audience` and `customers_only`, `list_newsletters`, `draft_newsletter`
and `search_site` only gain output keys, the builder schema gains the form property `news_consent`
(`tools/contracts.php` additive).

1. **Who gets it (A1, A4).** Under "Who gets it" a newsletter goes to everyone confirmed or to the confirmed subscribers
   of its language (a multilingual site), optionally only to customers – a won deal or a quote the customer accepted,
   offered while the sales pipeline or quotes is on. `Core\Audience` builds one recipient query (`Mailing::recipientsWhere`)
   for the number shown, the send guard, the campaign-name rule and the queue; an unknown audience or "only customers"
   with both features off is refused with the reason and Send disabled, never sent to everyone. A new newsletter always
   starts with everyone confirmed – it never copies the previous one's audience. The page says how many it is now and why
   nobody is in an empty audience. The `contacts` job links confirmed subscribers left without a customer record (50 a
   run), so they count as customers within minutes.
2. **The number you confirm is the number queued (A2).** The page and Claude's confirmation pass the number on; if a
   sign-up or an unsubscription changed it before the queue is written, nothing is sent and both numbers are shown to
   confirm again (`RecipientCountChanged`; the count, the status and the queue are one transaction). A scheduled
   newsletter's audience cannot change until it is unscheduled; at its time it is counted again, and with nobody in it,
   with an audience the site no longer allows or without the sender's company details it goes back to the drafts – the
   change log and an e-mail to its author say why.
3. **A restore never widens an audience (A3).** A newsletter scheduled today goes back to the drafts when a restore from a
   backup would bring back a different or an unknown audience (`RestoreLedger::widens`).
4. **News consent at the form (B1, B2).** A form can offer news by e-mail: the form property "Consent to news by e-mail"
   (`souhlas_novinky`, empty = not offered; the editor only suggests a wording) adds one unticked, never required box
   above the button, apart from the processing consent; not on a job application form or with Newsletter off. A tick only
   sends the confirmation e-mail. Both sign-up paths – the Newsletter element and the form – go through
   `Subscription::request`: nobody is subscribed before the link, a confirmed address gets nothing more, and from a form
   an address on the send register gets nothing and an unconfirmed one at most one e-mail in 7 days. A form with the box
   and no e-mail field gets a warning before publishing. The Newsletter element's default text now mentions the link.
5. **The proof of consent (B3).** With the confirmation e-mail the wording shown, the page and the form or element are
   stored from the published build, never from the request; they show under Consent in Subscribers, in the CSV (three new
   columns at the end) and in the personal data export, and they live and die with the subscription. The processing
   record names the proof (and the customer records with the pipeline or quotes on); the privacy policy template of new
   sites gains one sentence.
6. **A results line (C).** A newsletter that started shows sent, failed, skipped, unsubscribed through its own links
   (each unsubscribe link carries `&newsletter=<id>`) and visits from it (from the campaign statistics: with statistics on
   and a campaign name, for 400 days, otherwise "–" with the reason).
7. **Claude (MCP).** `draft_newsletter` sets `audience` (all | language) and `customers_only` – a typo is refused, a
   connection limited to drafts may set them. The confirmation of `send_newsletter` shows `recipients`, `audience`,
   `customers_only` and a `problem`, and binds the audience and, for "now", the number: a change after the yes needs a new
   code, and the send uses the number confirmed, never a recount. `list_newsletters` shows the `audiences` the site
   offers, each newsletter's `audience`, `customers_only`, `recipients_now` and `results`.
8. **The site search on its index only (D).** The 3.52-style search of rows without a search text is gone from the site
   search, the admin lists (an unindexed row is found there by its title and address only), the palette and MCP lists,
   together with the news alternative during a re-index. While rows wait, `/hledani` fills a 0.3 s slice itself and says
   "Some pages are still being indexed and may be missing."; MCP `search_site` answers `indexing: true`. Imports are
   searchable when they report done (each batch ends with a short fill), and a change of a component or of a collection's
   fields refills the rows it emptied at once (up to 1 s a request). System status says how many pages, items and news
   cannot be found yet.
9. **Smaller.** Features#newsletter (the links from Integrations and Subscribers) opens the folded mailing-service
   section: in the administration a link whose fragment names a folded section opens it.
10. **Updating.** Database 142: 0142 adds the six columns. Existing newsletters, drafts and scheduled ones keep going to
    everyone confirmed. Existing privacy policies do not get the new sentence – add it yourself if forms offer news.
    Right after an update from 3.52 or older, pages and collection items are not on the site search until the background
    job has filled their search text (minutes with cron; each search also fills a slice), and the search page shows the
    notice meanwhile. While news are re-indexed, a news item not yet rewritten is found only by the words its 3.52 index
    held: Cyrillic, Chinese, Japanese and Greek words in its title or intro, which 3.52 found, are missing until then – a
    short, time-limited regression against 3.52. A 3.53 site whose index is already filled notices nothing.
11. **Still open.** Subscriptions from before 3.54 have no stored proof (Subscribers says so). The proof is not sent to the
    mailing services. The privacy policy does not mention that a subscription can be matched with the customer records.
    No other audiences (an enquiry, an open deal), no saved segments, no per-recipient statistics, no collection items as
    newsletter content, no "Duplicate" and no list of failed addresses. More than 50 000 matching rows of one kind are
    still not counted or ranked (`SiteSearch::MAX_ROWS`).

Measured (`tools/bench-search.php`, 2000 pages, 20 000 items, 2000 news, local MySQL): the check whether rows wait
takes 0.012 s with nothing waiting (a full scan) and 0.009 s with the last item waiting; the index filled about 1900 rows a
second. 3000 rows right after an update without cron: the first search showed the notice and its own 0.3 s slice filled
about a third; one visit's slice filled the rest, or four searches alone.

## 3.53.0 – search finished: a stored search text for pages and items, a total of every match, every script, word forms in more languages (25 November 2026)

3.52 searched the website by reading raw columns with caps, so on a large site it could lose the best page, found words
that only sat in a link or a field name and showed a total that was just what it kept. 3.53 gives pages and collection
items a stored, normalized search text as news already had, keeps it fresh on every save and fills the rest in the
background. **Database 141** (one migration, 0141 `.sql`: `hledani MEDIUMTEXT utf8mb4_bin` on `ka_stranky` and
`ka_kolekce_polozky`, the unused FULLTEXT index over news dropped – on a large news table the update may take a moment).
**MCP:** no new tools or keys; `search_site` keeps `results / total / partial` and `total` now counts every match (up
to 50 000 of a kind) instead of the results kept.

1. **A stored search text (A1–A4).** `Core\SearchIndex` builds it (page: title, SEO title, description and the published
   build through `Core\SearchText` – components with their property values, the HTML element, carousels, gallery
   captions and other labels; item: name, description and the fields of `SearchIndex::SEARCH_TYPES`; cut at 200 KB).
   `NULL` means "to index": `Db::update` of a content column clears it, a change of a collection's field types, of a
   component or of an agent session undone clears the rows they touch, an import of a Kaleta export clears pages with
   components. Saving in the administration or over MCP indexes at once; the job `search_index` (after mail and
   webhooks, with what is left of the run: at most 20 s from cron, 1.5 s on a visit, 0.4 s where the host cannot send the
   answer first) fills the rest in batches and re-indexes news when `Search::VERSION`
   changes. The index is derived data: it is written outside the agent journal and left out of the export and page
   packages. System status shows how many rows wait and warns only when the last run filled none of them.
2. **The site search reads only the index (A5).** One streamed read per kind, the best 300 per kind ranked (the page with
   the most occurrences is no longer cut), a total of every match (up to 50 000 of a kind, `SiteSearch::MAX_ROWS`) and
   "Showing the best N of M." Rows the job has not filled yet
   are searched the 3.52 way until 3.54 removes that path.
3. **Every script and alphabet (A1, B1, B2).** `Search::normalize` version 2 keeps every script and folds the Latin
   letters of all European alphabets and Vietnamese ("strasse" finds Straße, "lodz" Łódź). One Chinese, Japanese or
   Korean character is a query; a CJK run is split from Latin letters and digits ("WordPress" finds "使用WordPress搭建网站"),
   and when nothing has every word of the query, a CJK run of three or more is tried by its first pairs (at most 4) and
   the result is marked partial. "R&B" and "e-mail" are phrases, an apostrophe
   splits a word ("l'hôtel" finds "hôtel"), a Cyrillic or Greek word no longer lists every news item in the admin.
4. **Word forms in more languages (B3).** Endings for Polish, Hungarian, Spanish, Portuguese, French, Italian, Russian
   and Ukrainian besides cs, sk, en and de, chosen by the language and the script of the word; the other languages
   match by word start (`Search::NO_STEMMER`).
5. **Admin lists, palette and MCP lists on the index (B4).** The Pages list, collection items, the palette and MCP
   `list_pages` and `list_collection_items` search the title, address and the stored text: **they now match visible text
   only** (text inside tags and JSON keys no longer matches) and fold ß, ł and similar letters; `list_collection_items`
   also takes a number as `search`, as `list_pages` does. The exact title comes first in the palette; status and kind tabs keep the
   search.
6. **Searched terms stay bounded (B6).** At most 2000 distinct new terms a day and language are recorded.
7. **Updating.** Database 141: 0141 adds `hledani` to `ka_stranky` and `ka_kolekce_polozky` and drops `ft_clanky_hledani`.
   The search keeps working between the file update and the migration and until the job has filled the index (rows
   without it are searched the 3.52 way, news during their re-index by their title and intro as well). What an existing
   site notices: admin lists and MCP lists no longer match text inside tags or JSON keys, the site search shows the
   total of all matches, backups grow by the visible text of pages and items.
8. **Still open.** The 3.52-style search of rows not indexed yet and of news during a re-index goes in 3.54. More than
   50 000 matching rows of one kind are not counted or ranked (`SiteSearch::MAX_ROWS`). The timing of the occurrence
   order on MariaDB is not measured (`SiteSearch::ORDER_BY_OCCURRENCES`). The languages of `Search::NO_STEMMER` match by
   word start only. While the news re-index runs, a news item it has not reached yet is not found by a word whose letters
   the database collation does not fold (œ, ð, þ, ı, đ, ħ, ligatures), or is shown only among partial results.

Measured (`tools/bench-search.php`, 5000 pages, 50 000 items, 5000 news, local MySQL, median of 5): a rare word 0.34 s
(3.52: 0.79 s), a common word 0.63 s (0.47 s, but now reading all 60 000 matching rows to count every match), two words
1.01 s (0.82 s), two words without a full match 0.60 s (1.89 s), Cyrillic 0.46 s and Arabic 0.55 s with every match
counted; peak memory 3.8 MB against 9.5 MB. After the update the job filled 60 000 rows in one or two cron runs; without
cron it takes one short slice a minute – minutes on a small site, longer on a large one or on shared hosting. Backups
and off-site copies grow by about the size of the visible text of pages and items. MariaDB correctness is covered by CI;
its timing was not measured.

## 3.52.0 – finding things: one search for the lists, Ctrl/⌘K across every record, a ranked site search, search in the header, what visitors search for (24 November 2026)

The administration finds any record a person may open – regardless of diacritics, word order and kind of record – the
same way from the palette, from the lists and over MCP, and the website gets one ranked list of results with the matched
words marked, Czech, Slovak, English and German word forms and a search icon for the header. **Database 140** (one
migration, 0140 `.sql`). **MCP:** new tools `search` and `search_site`, `list_pages` gains `search`, `get_stats` gains
`site_search`; additions only (`tools/contracts.php` additive).

1. **One search for the lists (A1).** `Db::likeWords()` splits a search into at most 6 words (cut to 100 characters);
   every word must match one of the columns, in any order, compared as `column COLLATE utf8mb4_unicode_ci LIKE ?` with
   `%`, `_` and `\` escaped – "dvorak" finds Dvořák, "novak jan" finds Jan Novák. `Db::likeJson()` searches JSON text in
   all three ways it is stored (letters as they are with plain or escaped slashes, the old `\uXXXX`). It replaces the
   hand-written copies in Contacts and companies, Deals, Quotes, Applications, Internal files, Prices, the Notebook, the
   Pages, Media, Enquiries, News, Redirects, Change log and Subscribers lists, the link picker (`Admin\LinkTargets`) and
   the MCP tools `list_news`, `list_media`, `list_enquiries` and `list_collection_items` – a list and its tool share
   their columns (`Pages::SEARCH_COLUMNS`, `Media::SEARCH_COLUMNS`, `Enquiries::SEARCH_COLUMNS`).
2. **Enquiries (A2).** A name in the form data is found also with diacritics (the form stores it unescaped, only the
   `\uXXXX` form was searched), and the topic and the page are searched too. The total is counted first and a page past
   the end shows the last one; paging keeps the search and the kind (`category`), the filter form carries the kind, and
   the empty state knows a kind filter.
3. **Other people's drafts (A3).** `module=news&action=search_json` applies `Auth::articleScope()` always, not only with
   `edit=1`: an author no longer receives the titles and addresses of colleagues' unpublished news.
4. **The palette searches every record on the server (A4, A5).** Ctrl/⌘K asks `admin.php?action=palette_search` once
   (`session_write_close()`, `Response::NO_STORE`, one `fetch` with `AbortController`) and `Core\RecordSearch` answers
   with pages (name, address or SEO title, with "English · hidden"), news, collection items, media, enquiries, quotes,
   the person's open tasks, users, customers, deals, job applications and internal files – each kind only for whoever
   may open its section and with the condition of its list (`articleScope()`, `collectionItemListScope()`, the enquiry
   visibility, `Contacts::list`, `Deals::list`, `Quotes::list`, `Applications::list`, `InternalFiles::files`). The same
   name and the start of the name come first (`RecordSearch::rank`), at most 5 per group, groups in the order of their
   best row, "+ N more" to the section's list with `?search=` where the list can search. "Searching…" while waiting,
   "Search is not available – reload the page." after an error or an expired sign-in; the selection is kept by address
   so Enter opens the row it shows; the empty palette shows up to 8 recently opened records of this sign-in
   (`localStorage`, never on the server); `role="combobox"` with `aria-activedescendant`, key hints hidden under 720 px.
   `views/admin/layout.php` no longer reads 300 pages on every request; one `data-paleta-hledat` replaces four data
   attributes. Keywords that are searched but never shown (`Admin\Palette::KEYWORDS` – SMTP, GDPR, cookies, backups,
   2FA, logo, password…) lead to the settings tab or screen.
5. **Collection items (A6).** Items are searched by name, address and values (`Collections::itemSearch`, also MCP
   `list_collection_items`, which now reads the address too) and paged by 100 with the search, language, category, field
   filters and the Mine tab kept; a search without a match shows the filter empty state, not "The collection is empty".
6. **One paging, Found and marks (A8).** `views/admin/paging.php` (pages within 5 of the current one, the first and the
   last, a gap between) in Media, Redirects, Subscribers (numbered, no longer Previous/Next), Enquiries, News, Customers,
   Companies, Applications, the talent pool, Change log, Pipeline, Quotes and Internal files; Prices keeps its own.
   `Module::pageNumber()` shows the last page for a page past the end (Media, News and Subscribers showed an empty list).
   "Found: N" while searching; `mark_words()` escapes first, then marks the words in `<mark>` the way `likeWords` matches
   (case and diacritics ignored), `mark_snippet()` shows 140 characters around the first match in Enquiries and
   Applications. Media, Redirects and Subscribers say "Nothing matches the filter." with Clear filter instead of the
   first-use advice. Labels "Headline contains", "Name or address contains" and "Detail contains" became "Search:".
7. **News by their text, more columns (A7, A9).** News are found by a word of the title, the address or the text
   (`Search::newsWords()` – `hledani` through `Search::normalize()`, a word normalizing to one letter such as "C++" only in
   the title and the address) in the list, `list_news` and `search_json`. Pages also by the SEO title and the text, the
   change log also by the reason and the name, `list_media` also by the caption; customers by phone digits
   (`Contacts::phoneDigits` – a word of digits, `+` and `-` with at least 4 digits: "777-123"). `list_pages` takes
   `search`, which also takes a number, as does the search of `list_media`.
8. **One ranked site search (B1).** `Core\SiteSearch` (from `Front\Kernel::search()`) ranks pages, collection items with
   their own page and news in one list with one count and one paging (`news_per_page`, a page past the end shows the
   last one) – 3.51 showed at most 20 pages and items on the first page only and news apart by date. Only what a visitor
   of the language version sees: published, without a password, not in the trash, without noindex – noindex news are now
   left out too. The database picks the candidates (news: at most 300 whose normalized index has a word starting with
   the query word; pages at most 500 and collection items at most 2,000, the likely matches first), PHP scores them: a
   word in the title +100, the exact form and the whole word +5 each, occurrences up to 20 a word, news of the last 90
   days +3. `NewsRepository::search()` (MATCH), `Search::find()` and `Search::query()` are gone; `Search::complete()` runs
   as the background job `search_index` instead of on every search. `/hledani` stays uncached, noindex and at 30 searches
   a minute.
9. **Word forms, two letters, letters and scripts (B2).** `Search::stem()` and `Search::terms()` take Czech, Slovak,
   English and German endings off the query word (a stem of at least 4 letters, words with digits untouched), with the
   inserted Czech and Slovak "e" – "stavbách" finds "stavby", "koupelna" finds "koupelen". A text word matches when it
   starts with the query word or its stem, so "IT" finds "IT" and not "sit amet"; queries from two letters
   (`SiteSearch::MIN_LENGTH`, also in the listing form, the 404 page and the Search element). When nothing has every
   word, results with some of them are shown and the page says so. Rows with letters the collation does not fold like
   `Search::normalize` (`SiteSearch::FOLDED`: ß, ł, đ, ø, æ) stay candidates, an Arabic or Hebrew query reads every visible
   row, and words in Chinese, Cyrillic or Greek are searched as typed, anywhere in the text.
10. **Snippets and the results page (B3).** A snippet of about 30 words around the place with the most query words, cut
    on the original text's word boundaries (ß and æ no longer shift it), escaped, with the matches in `<mark>`
    (`.vypis-stranky mark` in the secondary colour without a background, layer `sablona`); a news item whose title and
    intro miss a word takes its snippet from the full text. Each result shows its kind (`.vypis-stranky-typ`); the page
    title is "Search: …"; with no result the page gives advice and the menu pages as the 404 page does. Search results
    list news as plain entries, no longer as cards with images.
11. **Search in the header (B4).** The Search element has an appearance (`podoba` – MCP `appearance`): *Field with a
    button* (as before) or *Icon that opens the field* – a magnifier button with `popovertarget` and the field in a
    popover (Popover API, no script, anchor positioning flipped to the other edge before it leaves the screen, mirrored
    on right-to-left pages). New header template **With search** (`hlavicka:s-hledanim`: logo, menu, search icon) in the
    template picker and `apply_part_template`.
12. **What visitors search for (B5).** `ka_search_queries` (`{search_queries}`: day, language, query, searches,
    without_result) counts searches per day – only with statistics on, only page 1, never for bots or signed-in people,
    never a query with an @ or six digits; lower case, at most 60 characters, no IP and nothing about the visitor. Kept
    400 days (the daily clean-up, `Retention::FIXED`). Statistics show **Searched terms** and **Searches without result**
    (top 20 each), `get_stats` gives `site_search` (marked untrusted – visitors typed it).
13. **MCP.** `search` (alias `hledej`, read-only, on demand) runs `RecordSearch` with the rights of the connected user
    and returns `results` (`type`, `id`, `title`, `note` in English, absolute `url`) and `totals`; it never lists user
    accounts, and job applications, the job enquiries still moving and the tasks about applications only while
    `applications_claude` lets Claude read them. `search_site` (read-only, on demand: `query`, `language`, `limit` 1–50)
    returns `results` (`type`, `title`, `url`, `snippet` as plain text), `total` and `partial`. Both mark `results`
    untrusted. Sizes: work 53,109 → 53,191 bytes, essentials 47,745 → 47,838, migration 47,852 → 47,941, fleet 27,280,
    every tool 211,305 → 213,868.
14. **Review fixes.** Pages and items with ß, ł, đ, ø, æ (and `\u`-escaped item JSON) are found again, typed either way;
    words in non-Latin scripts find news by title and intro as 3.51 did; the 300 news candidates count only word starts
    of the normalized index, so short queries on large sites keep real matches; the snippet prints the window it scored;
    searched terms are deleted by the daily clean-up, not by chance; a one-letter word no longer hides news found by their
    text; MCP `search` respects `applications_claude`, leaves out user accounts and writes its notes in English;
    "Recently opened" belongs to the sign-in (another person's list is forgotten, never shown); "+ N more" of job
    applications opens the list with every status; the search icon's popover stays on the screen; the palette field
    becomes a combobox only with the script, and each result link is itself the option (axe: no link inside an option).
15. **Updating.** Database 140: 0140 creates `ka_search_queries` and drops the FULLTEXT index `ft_clanky`, which no query
    used (`ft_clanky_hledani` stays). Search and Statistics keep working between the file update and the migration. What
    an existing site notices: one mixed list of site search results with news as plain entries, noindex news no longer
    found on the site, the news index filled by the background job instead of the first search, and the palette no
    longer finds a job application by `#number`.
16. **Still open.** MariaDB 10.6/11.4 collation behaviour is checked only by CI. Old `\uXXXX` JSON rows are found only
    when the word is typed with diacritics. Enquiry kind and status tabs drop the search when clicked. Users, collection
    items and tasks have no "+ N more" link (their lists cannot search). An index table for the whole site and dropping
    `ft_clanky_hledani` wait for measurements.

## 3.51.0 – honest sending: the send register, pause and the brake, the sender named, testimonial requests to customers, MCP room (22 November 2026)

A newsletter never reaches an address that bounced or said no, the sender can stop a bad send and a send that keeps
failing stops itself, and the MCP work set and server instructions have room again. Added by the owner on 22 November
2026: team totals that reassignment cannot plant (SECURITY-3, N148), the application form watch on collection item
templates, and the e-mail texts a lawyer should check, shipped as marked, editable defaults. **Database 139** (two
migrations, 0138 `.sql` and 0139 `.php`). **MCP:** shorter descriptions, `send_newsletter` gains `pause`, new output keys
only (`tools/contracts.php` additive).

1. **The send register.** Addresses that a mail server refused as non-existent at RCPT (enhanced codes 5.1.1, 5.1.2,
   5.1.3, 5.1.6, 5.1.10 – never codes about the sender) and addresses whose owner pressed "do not write to me" are
   remembered as one-way fingerprints only (`Core\SendRegister`, kinds `bounced` and `refused` in `ka_restore_ledger`,
   outside every backup). A bounce is recorded when its newsletter ends and only when that newsletter delivered at least
   one e-mail, so a server that refuses everyone can never fill the register. Newsletters and testimonial requests skip
   register addresses without an attempt. An administrator lifts a bounce on Subscribers (`subscribers.lift`); a refusal
   ends only with a new confirmed sign-up, and an address on the register gets the confirmation e-mail at most once in 7
   days. Erasure keeps the fingerprint and says so; `find_personal_data` names it (`register`), the processing record
   explains it.
2. **Sending.** A newsletter under way can be paused, resumed and cancelled (Newsletters; `send_newsletter` `pause: true`
   in MCP, at once and without a code – resume and cancel stay in the administration). **The brake:** 5 failed SMTP
   attempts among the last 50 since the start or the resume pause the send and e-mail its author once; refusals of a
   recipient's address do not count while the same window delivers, failures before SMTP (demo, invalid address) never
   count, and when the window delivered nothing its rows go back to the queue (keeping their attempts, marked by the reply
   `brake`) behind every other due row, so a few dead addresses at the head of a list cannot stop a send again after every
   resume; ordinary retries (a greylisting 4xx) keep their 15 and 60 minutes and go in list order as in 3.50 – also after a
   resume, for an attempt cut off mid-delivery and for a send under way during the update from 3.50. A pause made
   in a Claude session is not taken back by undoing the session. A refused address fails at once (no three
   retries); temporary failures keep the retries. A paused send is cancelled after 7 days (also with SMTP switched off),
   cancelled queue rows are kept for a day for the hourly limit, and deleting a newsletter keeps the rows of the last hour
   until the limit no longer counts them. Each attempt stores its stage and reply code
   (`Core\Mail::lastResult()`); the per-row claim re-checks that the newsletter is still sending, so a pause or a second
   cron process cannot send more. When a newsletter ends, recipients = sent + failed + skipped (`skipped_count`). A
   restored backup brings a paused newsletter back cancelled, never resumable. Warnings before sending (missing SPF or
   DMARC, a connected mailing service) on the form and in `list_newsletters`; System status and the hand-over checklist
   name a missing sender and a paused newsletter.
3. **The sender and the reason.** A newsletter needs the company name and postal address (Business details): without
   them it is refused, and a scheduled one goes back to draft with a change-log line and an e-mail to its author. Three
   texts per language on Settings → Mail – the sender line (`mail_identity`), why the newsletter arrives
   (`newsletter_reason`) and the refuse line of a testimonial request (`mail_refuse_text`) – with translated defaults
   marked "default wording – not legal advice; have it checked". An empty field always means the default of the reader's
   own language (`Settings::wording()`). Claude cannot change them. Newsletter links to fewer than five reachable
   recipients (confirmed subscribers not on the register) carry no campaign name; from five `utm_campaign=<subject>-n<id>`.
   The addresses are read and compared with the register only when the number can be below five
   (`Mailing::reachableForCampaign`). After the owner's review of the texts (23 November 2026): the default sender line
   adds `{{registration}}` – the company ID and the register entry from Business details as one sentence in the e-mail's
   language, nothing while neither is filled in (`SenderIdentity::registration`) – and the newsletter footer links to the
   privacy policy of its language version (`cookies_policy_url`, the default language's when a version has none; no link
   without one). A testimonial request stays a message within the business relationship: refuse line kept, never sent
   without the sender.
4. **Subscribers.** The language version a person signed up in is stored (`ka_odberatele.language`, backfilled from the
   sign-up address or the contact); Subscribers show the confirmed and waiting count per language, the register counts,
   a Language column on multilingual sites and a bounced or refused mark per row; the CSV gains the language.
5. **Testimonial requests.** E-mailed only to a customer – a won deal (Pipeline) or a quote the customer accepted (Quotes)
   – once per enquiry, never to a register address, and only when the sender line can be filled; the e-mail is in the
   language of the enquiry's page and ends with the sender line and a refuse link. Otherwise the request is created and
   the screen and `request_testimonial` (`reason`) say why it was not e-mailed, with the link to pass on. The refuse page
   (`/_testimonial/<token>?refuse=<code>`) works as long as the request exists, also after the form expired, and only for a
   request whose e-mail carried it (a link handed out by hand or a request from before 3.51 refuses nothing) and only with
   the code of that e-mail – random, stored only as a hash (`ka_testimonial_requests.refuse_hash`), so the form link the
   screen and `request_testimonial` return cannot refuse for the customer, and a new signing key leaves the refuse line of
   a sent e-mail working. A GET
   only asks, the button records the refusal and ends a newsletter subscription. No address is in the link or on the page.
   When the mail server does not answer, the message waits in the mail queue (with the link's expiry, so a backup leaves
   its body out): the request counts as e-mailed (once per enquiry), its refuse link works, and `request_testimonial`
   answers `sent: true` with `queued: true` (additive). The queue retries for about half a day; when it gives up, the
   request no longer counts as e-mailed and refuses nothing (`ka_testimonial_requests.mail_id`, `Testimonials::settle`
   with the mail queue), so the enquiry can be asked again. A queue row restored from a backup is no give-up – the backup
   marks the row whose body it left out (`Mail::LEFT_OUT_OF_BACKUP`), and the live queue may have delivered it since: that
   request stays e-mailed and refusable. Only when not even the queue row could be written is nothing recorded.
6. **MCP.** Release tags are gone from the descriptions of the focused sets and five long descriptions are shorter: work
   53,998 → 53,109 bytes, essentials 48,132 → 47,745, migration 48,257 → 47,852, fleet 27,433 → 27,280, every tool 211,305.
   The QUOTES instruction block is 417 bytes (was 817; the prompts `office_day` and `set_up_quotes` carry the detail); the
   instructions as served are 6,904 bytes (base), 7,776 (every block but the fleet one), 7,534 (base and fleet). New
   output keys: `site_info.connection.tool_set` and, for a connection that lists every tool, `connection.hint`;
   `list_newsletters` and `send_newsletter` give paused, cancelled and skipped counts, `paused_at`, `pause_reason`,
   `cancel_on` and `warnings`; `request_testimonial` gives `reason`; `find_personal_data` gives `register`. My account
   and the consent card show the cost of an "all tools" connection.
7. **Team summary.** Enquiries, tasks, deals and quotes record who last changed the responsible person (`assigned_by`,
   stamped only when the person changes; a rule of the site leaves it empty; existing tasks take their creator). Work the
   viewer put on someone else – a reassigned task, an assigned enquiry, a changed deal or quote owner, a colleague's deal
   the viewer won or a quote the viewer marked accepted – no longer lifts a count over the threshold of the viewer's team
   totals. Totals, the administrator's per-person rows, the monthly report and MCP keys are unchanged.
8. **Job application forms.** The hourly watch covers the published item templates of collections: any form in the item
   template of a jobs collection (also inside a component) and a form with the purpose "job applicant" elsewhere. It
   rings when item pages are switched off or the form is hidden, never because the last vacancy closed.
9. **Updating.** Database 139: 0138 adds the columns of the release, 0139 backfills subscriber languages and task
   assigners and counts every testimonial request made before the update as e-mailed (which ones were is not recorded),
   so those enquiries are not e-mailed a second time – but never as refusable: their e-mails carried no refuse line. What an existing site notices: a newsletter without the company name and address is refused (and a
   scheduled one returns to draft); testimonial e-mails follow the customer rule; newsletter links to fewer than five
   recipients carry no campaign name; a refused address fails at once instead of after three attempts.
10. **Still open.** Team summary: anyone with Enquiries can set a colleague's finished enquiry back to open, and an
    enquiry routed by a department rule counts for its person (N148 stays partly open). Category templates of collections
    are not watched; the builder locks of a jobs template's form still decide by purpose. Resume and cancel of a
    newsletter only in the administration. A testimonial request e-mailed after a backup was made is gone after restoring
    that backup, so its enquiry could be e-mailed once more. The default e-mail texts wait for a lawyer's review (approved wording ships in
    3.51.1). Lows left in touched files: L2, L8 (`Core\Mail`), N151 b (`Core\Health`), N129–N132 (applications).

## 3.50.1 – gate fixes: whistleblowing limits, retention confirmed, application forms locked tighter, Core without admin calls, the whole guide (22 November 2026)

The fixes of the four-view re-audit after 3.50, the gate before 3.51: the one confirmed Medium finding (a whistleblowing
report over the server's post limit came back as "could not be verified" with everything gone) and the guide gap the
product review rated Medium are closed, with the cheap confirmed Lows. **No database change:** no migration,
`KALETA_DB_VERSION` stays 137. **MCP:** no tool, parameter or description changes (`tools/contracts.php` shows no
difference); one new refusal text.

1. **Whistleblowing.** A report whose files are over the server's post limit is answered with **413** and the real limits
   (`Form::messages('size', …)`) before the antispam check, so no attempt is counted and nothing is stored. The report form
   carries `Form::limitAttributes` and the file input `data-max-bytes`; the browser checks the files before sending
   (`image/web.js`, bound to `form[data-file-too-large]` so it works without a post limit too). The report form has no
   `data-formular`: a report's text is never kept in the browser. When the post limit is below 5 × 10 MB the hint names
   the real total (`Whistleblowing::attachmentHint`).
2. **Retention.** A shorter period sent through the old fields of Enquiries, Applications, Quotes or Whistleblowing is no
   longer saved at once: `Retention::saveOrHold` saves what is not harsher and redirects to the confirmation screen of
   Settings → retention with the held values; a longer period still saves at once. `Retention::saveUnconfirmed` stays for
   `update_settings` only. `Core\Whistleblowing::saveSetup` returns the held value.
3. **Job application forms.** Without the Applications section nobody can publish a build that hides a published
   application form or one of its ancestors in any style state, or that adds a form with a file field that is not an
   application form (`Build::shadowedApplicationForms`, refusal `Build::APPLICATION_FORM_SHADOWED`), and nobody can delete
   a pop-up or component that holds one, in the admin or through `delete_popup` / `delete_component`
   (`Publisher::guardRemoval`, refusal "nothing was deleted") – nor revert a site part or delete a header or footer
   variant that holds one (Site parts, `save_part_variant` with `delete`). `Publisher::guard` takes the `App`: an unset
   `Build::$purposeAllowed` is decided by the signed-in person; imports and the CLI with nobody signed in stay allowed.
   A permitted publish of such a build by someone without Applications writes a change-log line in Applications. Drafts
   are never refused. Without Applications, an earlier "true until" date or a password on a visible page holding a
   published application form, the trigger "only by clicking", pop-up rules that show it in fewer places
   (`Popups::rulesNarrowed` – the order of the lists and pages the form cannot offer do not count; the settings form lists
   at most 500 pages and keeps chosen pages it did not list, `Popups::keepUnoffered`, so a harmless save on a large site is
   not refused), a draft class that would hide the form (`Publisher::guardClasses`) and a file form in a component placed
   beside one are refused too. A class added to the form or an ancestor counts only when its style hides (on the site
   or in the draft look), and display conditions only when they are narrower than the published ones – a spacing class,
   a move into a section with classes or a later "until" date publish. **These locks guard against ordinary and accidental changes; they are not a wall.** What
   they do not stop is covered by the hourly **application form watch** (`Builder\ApplicationFormWatch`, background job
   "Job application forms that can no longer be reached on the site"): a page, pop-up or site part whose published build
   holds an application form (also through nested components) is reachable while the page is visible, not in the trash,
   without a password and still true, or the pop-up is switched on, true, in its period, limited to places that exist (a
   chosen page that can show, a collection with item pages or a visible category, or news) and has a trigger a visitor meets (not by click, at
   most 10 pages, 120 seconds or 100 % scrolled), or the part is the default one or a variant for a page that can show or
   for other content, and the form is hidden neither by a style, display conditions
   nor a class whose published style hides. When one that was reachable is not, every user who may open Applications gets
   one notification in the bell, "A job application form can no longer be reached on the site", naming the page, pop-up
   or part (or "deleted page", "deleted pop-up", "deleted site part" when it is gone), leading to Applications
   (instant or daily e-mail by their own choice); it is removed when the form is reachable again. The last state is the
   internal setting `application_forms_watch` (the reachable ids by kind, under 60 kB). The watch reads only builds that
   mention an application form or a component, one row at a time, and notes its run before the scan (its first run too),
   so a scan that dies is not retried every minute. Not watched: the item template of a collection (the form on an item
   page, e.g. of the jobs preset). Dropping the value of an address-parameter display condition counts as wider.
4. **Mail and backups.** A notification copy meant only for the queue is delivered once when the queue cannot be written
   (`Core\Mail`), and an error-log line is written when that fails too. An FTPS listing or delete over cURL no longer
   recreates a removed folder (`RemoteBackup::ftpsCommandOptions`), and a dot-named entry is never taken for deleted by a
   listing (`listingLacks`).
5. **Administration.** Confirmations before removing a Transfer report or import, a blueprint and time off of booking
   staff, and before loading an older look over an unpublished draft; the two Transfer deletes answer with a message. Empty
   states with a first action in the change log (with "Show the whole log" after a filter), Facts, Claude sessions and the
   Fleet roll-out; the Claude sessions and Add-ons tables scroll inside their box on a phone. Success, error and warning
   colours come from the admin tokens and stay readable in dark mode. "Dashboard" instead of "start screen"; "e-mail" in
   three texts. A refused draft comment keeps its text, quote and element, and the error is announced.
6. **Guide.** Every section of the administration and every Settings tab has its text in `docs/guide.md` and the Czech
   handbook `docs/prirucka.md` (unit 4650 checks it); chapter 1 describes the three install profiles and the four ready
   roles; six new chapters (19 My work and My account, 20 Media library, 21 Statistics and the change log, 22 Notebook,
   scheduled runs, blueprints and integrations, 23 Fleet console, 24 Add-ons and the other settings). In the admin, a
   guide chapter can cover whole tabs (`tabs` in `Admin\Guide::CHAPTERS`); Privacy and My account are listed for everybody;
   new chapters `account`, `site-settings`, `claude-notes` and `changelog`.
7. **Code.** Core no longer calls into the administration or the site for page slugs (`Core\Routes::RESERVED_SLUGS`,
   `slugReserved`, `Core\Clock::edited`), enquiry spam and attachments (`Core\EnquiryVisibility::NOT_SPAM`,
   `Core\EnquiryFiles::delete`), redirects (`Core\RedirectStore`) and the statistics switch (`Core\StatsGate`); the old
   names stay as one-line forwards (unit 4632); the campaign text of a lead lives in `Core\Campaign` (`Front\Forms` forwards).
   Frozen layer exceptions 70 files / 181 references → 57 / 137 (the scheduler names the application form watch). 105 unused
   imports and 10 unreferenced public members are removed (each checked against 3.42.0, 3.49.0 and 3.50.0, so old code
   in memory during an update calls nothing that is gone). Unit 4630 keeps every import named in its file; unit 4634
   stops the number of files over 1,500 and 1,000 lines from growing (10 and 21). Three source pins became behaviour
   checks (pin ceilings 300 / 307).
8. **Updating.** No database change. Nothing Claude sees changes.
9. **Still open.** Team-summary counts that reassignment can plant (owner decision at the start of 3.51); slack in the MCP
   work set (first step of 3.51); splitting the largest classes (`Front\Kernel`, `Core\Booking`, `Core\WebImport`).

## 3.50 – debts and measuring: imports that cannot stall, locked application forms, settings declared once, public addresses in one table (21 November 2026)

A release that pays debts instead of adding features: the two open Medium findings (an import that one page could stall,
and import redirects that rewrote live links) and 29 Low findings are closed, Fleet gets a fix page for every check, five
screens of the administration get simpler, and two pieces of code that every request runs through are rewritten against
a record of 3.49 – the public addresses are one table and each setting is declared once. **No database change:** no
migration, `KALETA_DB_VERSION` stays 137. **MCP:** no tool, parameter or description changes (`tools/contracts.php` shows
no difference); `reply_to_application` gains the output key `text_sent`.

1. **Import of an old site.** One page can no longer stop an import: `WebImport` saves the page in progress with its
   attempts before reading it, and a page on which two batches died without progress is skipped with the error "stopped
   the import twice" (`WebImport::PAGE_ATTEMPTS`); a heavy page that still downloads new images or files in each batch is
   finished, not skipped (`WebImport::attemptsUsed`). The widget recognisers compare by set and read a container's ids
   once (`HtmlWidgets`); a part with more than `HtmlWidgets::MAX_TRIGGERS` (200) panel buttons stays text with an
   attention line; `OldPage::index` reads at most 200 selectors of a rule. The image and file limits count per page, and
   a page pauses 20 s past the batch end (`ImportPaused`); the next batch takes it again and reuses the downloads.
2. **An old address already used here gets no redirect.** `WpImport::redirectRefusal` (public static) now answers for the
   website import and `Import\Batch` too: an old address that a page, item, news article or category of this site already
   uses, one that redirects elsewhere, or one that is not literal gets no redirect and no healing of links, and the result
   lists it. Before, such a redirect rewrote links in menus and builds that pointed at the live page.
3. **Video, sound and imported media.** `data-src` of `video`, `source` and `audio` becomes `src` before the files go into
   Media; `audio` joins the linked files; a sound or poster that stays outside Media is left out with a note. A Kaleta
   export accepts a second extension only for Kaleta's own image siblings (`photo.jpg.webp`, `photo.jpg.avif`). Media
   deletes files with imported names, inside `media/` only (`realpath`, never a folder); a row whose file could not be
   removed is kept with a message, in the admin and in `delete_media`.
4. **Job applications.** Without the Applications section nobody can change the recipients or the hidden copy (Bcc) of a
   job application form (`Build::LOCKED_RECIPIENTS`, like its Purpose), publish a build that drops such a form, or drop it
   with **Return page to text**; the administrator still can. Restoring an older version cannot bring back old recipients
   either: the restore keeps the draft's, and a publish that would change a published form's recipients is refused
   (`Publisher::guard`). A job is matched to an application only while its page is
   visible. A template reply through Claude fills the applicant's name like an automatic e-mail (`text_sent` in the
   result). System status says that CVs sealed before a key move still open with the old key.
5. **Signatures.** E-mail signature photos come from Media only (`Colleagues::photo()`); a hidden Team record signs mail
   only as an administrator's own choice; a signature never shows the sign-in name (the local part of the e-mail, else the
   company name); the signature template is for administrators.
6. **Privacy, sign-in and backups.** Team totals are shown per count only when two other people share it, and tasks the
   viewer created for others do not count. A scheme or port change of the site address asks for the passkey confirmation
   too. `log_activity` refuses a text shaped like a merge note. A later change keeps the first text and blueprint of an
   unseen instructions notice. An unreadable CAPTCHA secret keeps the CAPTCHA on and `captcha_fail_open` decides. An
   off-site copy counts as deleted only on a positive answer – `DELE` ok, a listing that succeeded without the name
   (walking up when the folder itself was removed, `RemoteBackup::goneFrom`) or S3 `NoSuchKey`; files that failed
   `DELETE_TRIES` times go last in each run. A restore names the sources whose erasures it could not apply again; System
   status has rows for a self-check that never ran or could not ask the site.
7. **Forms and files.** After the first failed delivery the other copies of a form notification are queued without a try,
   and queued notification bodies expire with their links. Enquiry attachments get the content check of uploads. Without
   fileinfo an MP3 needs valid frames and documents are scanned in 1 MB pieces; System status says what fileinfo adds. A
   form without recipients no longer claims "the recipients of the form". Only a signed, live link waits for the sign-in;
   a download opened from another site (a link in webmail) shows one **Download** button, and the change-log line comes
   with the real download.
8. **Texts: `Html::safe` keeps a list of elements.** An element that is not on the list (an old custom element, `marquee`)
   is unwrapped – the element goes, **its text stays**. `src` and `poster` stay only on images and media, `href` only on
   `a` and `area`, `cite` only on quotes and `del`/`ins`; the importers' `kaleta-widget` is on the list. Compared on the
   texts of the demo and starter sites, the library sections and the audit's payloads, only unknown elements differ.
9. **Fleet.** Every check has a fix page in the console (`fleet&action=fix&check=<id>`, `Fleet\Checks::HELP`): what it
   checks, how to fix it once, the sites that fail it as links and a tick from the stored heartbeat; linked from the
   health matrix and Today. Read-only (parity row `fleet_health`). A waiting security release comes before a failed
   update (reason `security:<version>`), so an accepted "update failed" reopens; an accepted "no report" holds at most 7
   days from `accepted_at` (`Acceptances::lastDay`). Plainer words: "Site is down", "A11y", "Updates on its own".
10. **Administration.** The phone menu is one column for a short menu, and View site and Sign out share one row; a role's
    sections are grouped like the menu with the level under its own legend; a new page shows the title and the start
    choice and folds everything else under **More settings** (open on a value or an error); the customer page lists the
    next open task of each of its enquiries and deals (deals only with the Pipeline); the deal page says the stage once and
    clamps the title to two lines on a phone; the agency logo is picked from Media. The guide gets chapters 14–18 (Sales,
    Customers, Job applications, Internal files, Privacy and retention) in `docs/guide.md` and `docs/prirucka.md`, and
    every menu module points at an existing chapter (unit 4568).
11. **Code: public addresses are one table.** After the page cache, `Front\Kernel::ROUTES` holds rows `[method, exact path
    or anchored pattern, handler]`, tried top to bottom; a private `route…()` method returns `null` for "not mine"
    (feature off, wrong token), so every fall-through of the old `if` chain stays. The gates before the cache stay as code;
    `handle()` is 57 lines. The talent pool word `application-consent` joins `Routes::NEWS_RESERVED`. A record of 3.49
    (391 requests) answers identically; smoke 4530 replays 74 of them from `tools/contracts/front-routes.txt`.
12. **Code: each setting is declared once.** `Core\Settings::DECLARATIONS` beside `DEFAULTS` carries the tab, the form type
    and the flags `secret`, `export`, `mcp`, `per_language` and `lazy`; code asks `Settings::fields()`, `keysWith()` and
    `claudeMaySet()`. `Admin\Modules\Settings::FIELDS` and `Mcp\Tools::MCP_SETTINGS` are gone; `Vault::SECRET_SETTINGS`,
    `SiteExport::SETTINGS`, `Settings::PER_LANGUAGE` and `LAZY` stay as unread mirrors, because the `Settings` class of an
    older release reads them while an update runs (unit 4541 holds them equal). Claude may set exactly the settings it
    could set in 3.49, checked for every key, language variant and near miss. The screen bounds move to `Core\Settings`
    (`Front\Screen` keeps aliases); reading the declaration loads no other class.
13. Not done: the four layer moves that would bring the frozen layer exceptions under 60 (still 70 files) wait for a later
    release; a way to plant counts in the team totals by reassigning a task or an enquiry, found by the release review, is
    carried to 3.51.
14. Tests: unit 4500–4568 and 4590, smoke 4500–4566, 4592 and 4594, browser step 0360; `tools/fake-old-site.php` serves
    slow, killing and heavy pages. New admin strings in admin-cs, -de, -es and -de-du.

## 3.49 – replies with saved texts and attachments, choosing by search, files on a record, one absence for booking times (21 November 2026)

Replies to enquiries get the firm's saved texts, one sender and attachments; every long list of customers, deals, products
and files is chosen by typing; an internal file can be linked to a customer, company, deal or quote; and an absence in an
account closes the booking times of the person linked to it. Migrations 0136 and 0137 (two new tables);
`KALETA_DB_VERSION` is 137. MCP output only grows: `get_email_signature` gains `saved_replies`, `list_enquiries` a
`saved_replies` count, `save_internal_file` takes `link` / `unlink`, `list_internal_files` `linked_to`,
`get_internal_file` names its `links`, `get_contact` and `get_quote` count `internal_files`; no tool is removed and no
builder shape changes. The move of the MCP definitions and the split of the browser suite (planned for 3.48.1) ship here.

1. **Saved replies per language.** Enquiries → Saved replies (administrators and editors; migration 0137,
   `ka_saved_replies`, `Core\SavedReplies`): a tab per language version of the site, up to 30 texts each, a subject that
   may stay empty and the placeholders `{{name}}`, `{{topic}}` and `{{company}}`. The reply form of an enquiry offers them
   with the enquiry's language first and fills them in place (`saved_reply_json`, without a script `?saved_reply=`);
   `EnquiryReply::send` fills the placeholders again for every sender, so none reaches a customer. Claude reads them with
   `get_email_signature` and never writes them. The texts of a language switched off later are offered nowhere but keep
   their tab, marked switched off, until they are changed or removed. The palette offers the screen only to those who
   publish.
2. **One sender.** `Core\ReplyMail` sends the replies to enquiries and to job applications – From the site, Reply-To the
   person's own e-mail, the person's signature under the text and the customer's message quoted under it; the quote
   e-mail takes its Reply-To and signature from `ReplyMail::sender()`.
3. **Attachments chosen by a person.** A reply and the quote e-mail carry up to five files together under 5 MB
   (`Core\ReplyAttachments`, `views/admin/attachments.php`): internal files the person may open (ready, no SVG) and
   uploads. Nothing is stored and nothing waits in the mail queue (`'queue' => false`); a reply with files goes at once,
   a queued quote waits with its PDF only. The browser counts and measures the files before anything is uploaded (a file
   found by search carries its size too); an admin form over the server's `post_max_size` gets a size message instead of
   the expired-form error. The names go into the reply and quote history and are stripped by anonymisation; each internal
   file sent writes a change-log line. Never over MCP – an enquiry's text could ask Claude for a company document.
4. **Choosing by search.** `views/admin/pick.php` keeps an ordinary select as the value and the whole control without
   JavaScript; `image/admin.js` puts a combobox over it (arrows, Enter, Escape, a live region; Enter sends nothing while a
   search is typed and no row is chosen). Under two characters the options are filtered, from two the read-only search
   addresses answer (Contacts, companies, open deals first, products with the internal price as the note, ready internal
   files). Used on the deal form, in the quote editor and on the contact form; the deal form also takes **New customer…**
   (name and e-mail – an existing contact with the address is reused).
5. **Files on a record.** Migration 0136 (`ka_internal_file_links`, `Core\InternalFileLinks`): an internal file linked to
   a customer, company, deal or quote. One access rule – the person sees the file, may open the record's section with its
   feature on, and the record exists (an unknown record, one the person cannot open and an anonymised contact or quote get
   the same refusal). The record's page has a box with its files and **Link a file**, listing only files the viewer may
   open; the file's page lists its records ("a record you cannot open" without a name otherwise, the record as text while
   its section is off – a company's name only to who holds the section). Links go with the file, the record, an
   anonymisation and an erasure, a merge of contacts moves them. **The Attachments block offers them:** the reply to an
   enquiry lists the files linked to its customer, the quote e-mail those linked to the quote – unticked, only a person
   attaches. MCP: `save_internal_file` `link` / `unlink` (a live change, refused for a drafts-only connection, never
   journaled; every part of the call is checked before the first write and the links go last), `list_internal_files`
   `linked_to` (with the folder, search, tag and status filters), `get_internal_file` `links`, `get_contact` and
   `get_quote` `internal_files`.
6. **One absence closes booking times.** An absence now also closes booking times: when a booking person is linked to an account (Bookings → People → Account), any absence of that account – holiday, business trip, training, day off or away – removes their free times for those whole days as soon as you update; existing bookings and offered times are never moved or cancelled, only counted and labelled. Use “Link by e-mail” on the People list to link staff to their accounts.
   `Booking::calendar` reads `Absences::between` (whole days of the site's clock, nothing copied), so the element,
   `/_booking/*`, proposals, accepting a proposal, `book()` and MCP follow; the flash after saving an absence counts the
   bookings and offered times in those days, the booking detail labels them, the person's form lists the account's
   absences (days only). Deleting an account unlinks its booking person and removes its absences; a link to an account
   deleted earlier counts as no link and **Link by e-mail** reconnects it.
7. Internal: the 181 MCP tool definitions live next to their handlers (`<trait>Definitions()`, `Mcp\Schema`), proved
   against a stored record of `tools/list` (`tools/contracts/mcp-record/`, smoke 4360); `tools/test-browser.mjs` is the
   runner of `tools/tests/browser/` (`lib.mjs` and step files, `STEPS_FILE` lists every step); `Core\Quotes` is split into
   `QuoteLines`, `QuoteNumbers` and `QuoteIntake` (the old names stay as forwards) and the visibility of enquiry reads
   moves to `Core\EnquiryVisibility`.
8. Tests: unit and smoke 4410, 4435, 4460, 4485 and 4490 (the review fixes), unit 4360, 4370, 4400, 4401; browser steps
   0310, 0330, 0340 and 0350; `test-migrations.sh` covers 0136 and 0137. New admin strings in admin-cs, -de, -es and -de-du.

## 3.48 – Customers and the Pipeline as features with three profiles, the Sales and Addresses hubs, every retention period in one place (21 November 2026)

Customers and the Pipeline become features of their own that a new site starts without, the menu groups the Pipeline with
Quotes as Sales and Redirects with Broken links as Addresses, and every period for which the site keeps personal data is
set in one place with a confirmation screen for a shorter one. Migration 0135 (data); `KALETA_DB_VERSION` is 135. **MCP:
the one non-additive change of the release** – the nine contact and deal tools (`list_contacts`, `get_contact`,
`save_contact`, `log_activity`, `merge_contacts`; `list_deals`, `save_deal`, `move_deal`, `pipeline_summary`) need their
feature, so they leave `tools/list` on a site where 0135 found neither data, changed stages nor people given the sections.
Otherwise output only grows (`processing_record` gains `retention`); no parameter or builder shape changes. The move of
the MCP tool definitions next to their handlers and the split of `tools/test-browser.mjs` moved to 3.48.1.

1. **Customers and the Pipeline are features.** Two new catalogue keys, `customers` and `pipeline`, both off by default;
   the Pipeline needs Customers (`Extensions::REQUIRES`, closed by `enabled()` and `save()`). `Admin\Modules\Contacts`
   and `Pipeline` carry their `EXTENSION`; switched off, the module leaves the menu and answers "switched off".
   `Core\Contacts::link()` still links a contact to every enquiry, booking and confirmed subscription while Customers is
   off, so the clean-up, the erasure and later releases find the links; rights in `ka_uzivatele_prava` and roles are never
   touched.
2. **Three profiles derived from the catalogue.** Each `CATALOG` row names the lowest profile that includes it
   (`Extensions::PROFILES`: Website, Website with enquiries – the old defaults – and Front office with Customers, the
   Pipeline and Quotes); `Extensions::profile()` lists a profile's keys, `unavailable()` is the seam for a feature with a
   condition (none in 3.48). A profile is applied at install or by an explicit choice in Features and never changes a
   stored list. Features shows the profiles as a preselection that names what it would switch off with the records each
   holds and who sees the CRM sections, and links to their screens. The installer offers the profiles as cards and keeps the
   posted list of an older script.
3. **A switched-off CRM leaves no dead links.** A task, comment or notification about a contact or deal in a switched-off
   section names it as text "(section switched off)"; the contact timeline drops deal entries; the monthly report
   (`MonthlyReport::pipeline`), the team summary, the server instructions (`Translator::INSTRUCTION_FEATURES`) and the work
   set of `Mcp\Prompts` leave the pipeline out; `get_contact` and the contact and company timelines carry no deal with the
   Pipeline off; the privacy record keeps the customer and deal paragraphs while records exist; the personal data page names
   customer records without a link while Customers is off. A leaver's records in a switched-off section move to the
   recipient with the rest (`Handover::eligible`). Quotes with Customers off work on name and e-mail; `set_up_quotes` makes
   the first test quote for a customer by name and e-mail.
4. **Migration 0135 switches nothing off.** Self-contained data migration (`0135-customers-and-pipeline-features.php`): it
   switches Customers on where a contact or company exists or a person was given the section, and the Pipeline (with
   Customers) where a deal exists, the stages were changed or a person was given the section. "Given" means an own right of
   a non-administrator without a custom role, or a custom role naming the section that is not one of the shipped presets
   ("Client", "Office / sales" and "Enquiries only" of 3.28–3.44, in every admin language, counted only when changed). It
   only adds and is safe to run again. Because contacts are linked automatically, nearly every site with a form keeps
   Customers; only new installs get the lean menu.
5. **Sales and Addresses.** The Pipeline, Quotes and Internal prices are one menu item "Sales"; Redirects and Broken links
   are "Addresses" (`Admin\Hubs`). A tab can own a list of actions, so every price screen highlights Internal prices; the
   item counts the badges of the screens under it; the set-up links of Quotes and of the Pipeline's stages move to a small
   group on the right. Workspace goes from 7 items to 6 and Site care from 6 to 5. The link-check hint names Site care →
   Addresses → Broken links.
6. **Every retention period in one place.** `Core\Retention` is the registry of how long the site keeps personal data: ten
   periods (`PERIODS`: enquiries, job applications sent as enquiries, bookings – following enquiries –, customers without
   activity, quotes, job applications, the talent pool, closed whistleblowing cases, cookie consent records, off-site
   backups) with their range, what 0 means, the feature, what follows and a floor for a legal hold (all 0 now), the fixed
   periods with the constants they read (`FIXED`), and `HOLDS`/`held()` and an empty `kept` key on an erasure reserved for
   records kept by law. The daily clean-up is a list of named steps (`Notifications::cleanups`), each reading its number
   through `Retention::effective()`; unit 4330 proves the numbers equal the old reads for every zero and non-zero
   combination.
7. **Settings → Privacy and cookies → How long data is kept.** A field per period, bookings shown as following enquiries,
   off-site backups linked to Backups (saved from the Backups tab, a shorter value logged), the fixed periods read-only,
   the periods of switched-off features folded. A longer period is saved at once; one that makes data go sooner goes to
   `action=retention` (the numbers in the address, no session), which lists the change, its consequences and the records
   past the new limit, validates again (never clamps) and logs every shortening. Settings defers only the periods the
   screen can confirm (`Retention::confirmable`). The moved applications are confirmed only with the ticked confirmation
   beside their warning or a changed period, never with an invalid field (`Settings::confirmsApplications`).
8. **The sections link there.** Enquiries, Applications, Quotes and Whistleblowing show their period as a line linking to
   Privacy and cookies. Their saves write a period only when the old field is posted (`hasPost`): a page of 3.47 still open
   saves as before with a shorter value logged, a form without the field leaves the period as it is – until 3.50, which
   drops the old fields. `update_settings` logs a shorter `cookies_log_months`; `processing_record` gains `retention` rows
   `{key, label, value, unit, zero, editable, feature_on}`. The Privacy record, System status and the guide name the new
   place.
9. **Settings of sections.** A new Settings tab (`Admin\SectionSettings`) links the settings that live in the sections; the
   Bookings and Addresses forms are linked by anchor and their POST-only actions say nothing on GET. Both new screens are in
   the palette and the menu paths.
10. **The Pipeline board.** Stages move with 40 px arrow buttons that work without a script (`stageRows` takes the shift),
    above the row actions of `table.vypis`; a filter that matches no deal says so once above the board; a drop on Lost or
    Rejected asks for the reason in a server-rendered popover (on Applications with its own attribute
    `data-board-reason-pop`; the script opens only real popovers), and the board's messages are visible too.
11. Tests: unit and smoke 4300 (the smoke suite writes the feature list only through `features()` in `bootstrap.sh`, unit
    4300 guards raw writes; the installs post the two keys), 4330 and 4390; `test-migrations.sh` covers 0135 case by case;
    `test-update.sh` proves in three runs (`CRM_RUN=1|2|3`) that no admin section with data disappears and that roles and
    rights stay byte-equal; browser steps for the Addresses hub, the Sales tab row and a rejected card with its reason chip.
    New admin and installer strings in admin-cs, -de, -es and -de-du.

## 3.47 – one pattern: the screens of 3.38–3.42 on the patterns of 3.37, forms that name their file limits (20 November 2026)

The screens of 3.38–3.42 get the patterns of 3.37 (tabs, the record bar and two columns, one primary button, the shared
filter bar), forms with files tell the visitor their limits instead of losing the submission, and the findings of the
security audit of 20 November are closed. No database change; `KALETA_DB_VERSION` stays 134. MCP output only grows: the
check list of `get_build` and `save_build` carries form-limit findings; no tool, parameter or builder shape changes.

1. **`Core\Applications` split by seam.** `Core\ApplicationFiles` holds the CV checks, the sealed files and their lists,
   the download, the daily sealing and the sweep; `Core\ApplicationRetention` the deadlines, the confirmation of moved
   applications and the daily clean-up; `Core\ApplicationReplies` the templates, the received confirmation, replies and the
   bulk rejection. `movingCondition` and `movingLeft` moved to `ApplicationMove`, `monthCounts`, `countingChanged` and
   `movesIn` to `ApplicationCounts`. Intake, reading, status changes and deletion stay in `Core\Applications`, which keeps
   a typed forward and an alias constant for every moved member, so callers, migration 0120 and
   `tools/test-migrations.sh` are unchanged. Behaviour is unchanged; unit 4250 compares every forward's signature and
   every alias constant with its target through reflection. The code map in `docs/ARCHITECTURE.md` names the classes.
2. **A form with files over the server's limit returns to the form.** When a visitor sent more than `post_max_size`, PHP
   emptied `$_POST` and `$_FILES` and the form landed on the home page. A form with a file field now posts to
   `/form?form=<id>&source=<source>&back=<page>` (`Form::action`); `Front\Forms` finds the element in the published build
   and sends the visitor back with `result=size`, whose message names the form's limit per file and the server's for the
   whole form ("One file can have up to X MB, all files together up to Y MB"). Nothing is stored, mailed or counted; an
   unknown form goes back to the page, a back address that is not a path of the site goes home
   (`Core\Files::postLimit`, `Files::overPostLimit`). A refused file field says the file is too large or of a type the form
   does not accept; a required file field left out says "Please fill in this field correctly." (`empty=1`). **A web server
   that refuses the body itself** (nginx `client_max_body_size` answering 413, or a similar limit of Apache or a proxy)
   never reaches PHP, so Kaleta cannot send the visitor back – there only the browser check helps.
3. **The browser checks sizes first.** Each file field carries `data-max-bytes`, the form `data-max-post` and two
   translated messages; `image/web.js` sets a custom validity on change ("The file is larger than X MB.", "The files are
   larger than X MB together." – the second only for several files), so the browser blocks the submit and says why. The
   four hooks are reserved against custom attributes.
4. **The audit and Claude name limits the server cannot honour.** `Check::formLimits` (pure, the server's limits passed
   in) reports a form allowing more per file than the server accepts and file fields that together exceed
   `post_max_size`; the site audit (pages and site parts, kind `build`) and the check list of `get_build`/`save_build`
   carry it. `Check::builds` is unchanged. Unit and smoke 4280; the four web strings in the 13 site dictionaries.
5. **My account in six tabs** (`Admin\Account::TABS`): my details, absence, sign-in and security, Claude (only with the
   extension on), my e-mail signature and colleagues. Every form posts to its tab and a POST returns to the tab of its step
   whatever the address said (`Account::CO_TABS`); only what a tab shows is read. Old links with a fragment (`#claude`,
   `#two-factor`, `#passkeys`, `#backup-codes`, `#passkey-only`, `#absences`) are taken to their tab by
   `image/admin.js` (`data-account-tabs`), so links in older e-mails keep working; `#notifications` stays on my details.
   On a phone the tabs are a select. All in-product links point to the tabs; a new passkey returns to the security tab.
6. **Users as a hub.** Users, Roles and Departments are one hub (`Admin\Hubs`). A department has Edit before Remove and
   takes new enquiries from forms ticked as boxes (the site's forms, those that sent enquiries and those saved earlier, the
   last marked "no enquiries yet"). Colleagues shows A–Z or by department; the org chart is that view and
   `tab=org_chart` still answers. A head of two departments has one full card, then a short line.
7. **One primary button on sign-in.** The sign-in page has one primary button in every state: the password by default,
   the passkey in a browser that signed in with one here before. The flag is one `localStorage` entry (`kaleta-passkey`,
   read and written in try/catch) on the administration's sign-in page only – no cookie, nothing on the server – and it is
   set only after a sign-in without a password, not after a passkey used as the second step (`image/klice.js`).
8. **A bell for the deputy.** Being named as deputy (`deputy_named`) and an absence recorded by an administrator
   (`absence_added`) ring the bell through `Absences::announce`. The note carries the name and the dates, never the reason,
   and leads to My account (`Inbox::accountPlace`, in the list, the opened note, the instant e-mail and the daily summary).
   Whoever adds their own absence gets no bell; the deputy does.
9. **Folder audience.** A folder of Internal files says "and all departments below them" and shows the roles or
   departments only for the matching choice (CSS `:has`).
10. **Applications on the record template.** The application page uses the record bar and two columns of 3.37: the status,
    Reply and More (consent withdrawn, Delete for administrators) in the bar, the person as the page title (name, else
    e-mail, else "Application #N"). One Handling form (new action `handling`, parity `update_application`) saves the
    status, its reason and the responsible person – and writes only what the page changed: it carries what the form
    showed, so a colleague's move on the board or a new assignee meanwhile is never reverted. `status` and `assign` stay
    for the board. The list names its tab strips, shows the status tabs as a select on a phone, shows the bar of selected
    rows only once a row is ticked (CSS only) and names the buttons by what they do (Assign, Reason when rejected).
    **"Move by form" left the tab strip** and is linked from Applications → Settings.
11. **One board script.** `image/admin.js` has one `boardBehaviour(board, cfg)` for the Pipeline and Applications; the
    Pipeline keeps its sums and "today" chip, Applications get drag and the keyboard. Status answers `format=json`
    (`{ok, status, zprava}` or `{ok: false, chyba}` with 400). The board takes `job=all` ("All positions"; the board's own
    check – `filter()` stays the list's and MCP's) and each card then names its position. A column count keeps "N more"
    for the cards the server left out (`data-board-more`) after a move, and a moved card loses the "waiting" chip, the
    overdue look and the reject reason of its old status.
12. **Internal files.** The shared filter bar, the permanent banner moved into the empty states and the upload form, a
    head row with the folders (a select above five), Upload files as a details button and New folder. The upload takes
    several files, also from All folders with a folder to choose, and answers "Stored: N" with each refusal named; one
    change-log line per file. The file page has a bar with Preview, Download and More (Delete out of the Save form) and two
    columns. Preview (new action `preview`, parity admin) shows a raster image up to 10 MB or a text document inline with
    `nosniff`, `no-store` and a sandbox policy, with a change-log line; PDF, SVG and anyone who does not see the folder get
    404.
13. **Security audit of 20 November.** N171: the `javascript:` and `on…=` patterns of `FileSignature::MARKUP` look at most
    2000 characters ahead and take "/" as a separator (`<p/onmouseover=`, `<a/href="javascript:`); a tag still open after
    2000 characters counts as markup and a PCRE error no longer counts as plain text – 64 KB of `<a ` took 12 s per check
    without the JIT, now well under a second. I50: `E()` of `image/web.js` and `esc()` of `image/editor.js` also escape `'`
    and `>`. I51: the version compare and the comments the builder inserts as HTML are escaped on the server, and
    `Csp::withNonce` is called only with the four administrator settings, none writable through MCP (rules over the tree,
    no new source pin).
14. Dead admin styles removed (`.uchazec-detail/-hlavni/-bok`, `.obchody-bez-kroku`, `.napoveda-panel-nadpis`,
    `.obchod-posun`); a rule over the tree checks that every class `admin.css` styles is written somewhere. Tests: unit
    4250–4291, smoke 4260–4291, new screens in `test-english`, browser steps for the My account tabs at 390 px (light and
    dark, axe), the sign-in button, the Applications board (drag and keyboard), the application page, two files uploaded
    at once and the browser size check of a form file. New admin strings in admin-cs, -de, -es and -de-du.

## 3.46.2 – file checks without fileinfo, download links in form e-mails (20 November 2026)

A hotfix for hosts without the PHP extension fileinfo: on such a host every job application with a CV ended in a fatal
error (`Class "finfo" not found`) before anything was stored, so the applications were lost. With it, the notification
e-mails of forms carry a signed download link per uploaded file. No database change; `KALETA_DB_VERSION` stays 134; MCP
output only grows (`notification_copies`), no builder shape changes.

1. **One place asks what a file is.** `Files::mimeOf($path, $extension)` is the only caller of finfo; the five places that
   called `new \finfo` themselves (`Files::forbiddenContent`, `Applications::checkUpload` twice, `InternalFiles::check`,
   the alt-text suggestion of `Assistant`) go through it, and a unit test refuses `finfo`, `finfo_open` or
   `mime_content_type` anywhere else. With fileinfo the answer is finfo's, as before (a finfo that fails – an unreadable
   magic database – no longer crashes either).
2. **Without fileinfo, a signature allowlist.** `Core\FileSignature::sniff()` answers the content type for the extension a
   file claims only when its bytes confirm it: PDF `%PDF-`, OLE (doc, xls, ppt), ZIP for docx/xlsx/pptx with a
   `[Content_Types].xml` naming the main part of the kind and nothing macro-enabled and no `vbaProject.bin`, ODF and EPUB
   by their `mimetype` entry, RTF, JPEG, PNG, GIF, WebP, SVG as text, audio, video and fonts by their signatures, and text
   types (txt, md, csv, gpx, ics) as UTF-8 without NUL bytes and without page markup (a doctype, `<script>`, `<img>`,
   `<style>`, `<iframe>`, `<svg>`, a `javascript:` link or an `on…=` handler in a tag). A program (MZ, ELF, Mach-O) or a
   `#!` script is refused whatever its name; anything the allowlist cannot confirm is refused like a wrong type from
   finfo. It covers every attachment type of Media, every CV type and every type of Internal files.
3. **A form never ends in an error page over a file check.** `Front\Forms::process()` catches anything the check of a CV
   throws, writes one error-log line and the event `form.file_check_failed` (the form and the error's class, never the
   sender or the file) and answers with the existing "could not be stored" result – the application is not stored
   without its CV.
4. **sodium says so.** `Vault::requireSodium()` stops every encryption step of `Vault` and `SealedFiles` with a message
   ("The server lacks the PHP extension sodium …") instead of a fatal error about an unknown function; an application
   form answers "could not be stored".
5. **System status and the installer name both extensions.** Server rows "Extension sodium" (an error when missing) and
   "Extension fileinfo" (a warning, an error while job applications are on), also in `get_health`; without sodium the
   encryption-key rows that need it are left out. The installer requires sodium and recommends fileinfo (shown, never
   blocking). Updates do not check either.
6. Tests: unit 4230 (every type of the allowlist and the refusals – an .exe renamed .pdf, a ZIP without OOXML parts as
   .docx, a macro-enabled content type as .docx …; `Files::mimeOf` with and without finfo; the guard on finfo callers;
   the installer rows), smoke 4230 (a second test server with the switch `KALETA_NO_FILEINFO` of `Core\TestSeams` takes a
   job application with a PDF CV and stores it, refuses a program named .pdf, never answers 500).
7. **Form notification e-mails carry a download link per file** (Applications and Enquiries, forms in pop-ups too) –
   never the file. `Core\FileLink` signs a link to the existing download of the record (`module=applications|enquiries`,
   `action=attachment`) with the site's secret key over the section, the record, the file and an expiry 30 days ahead.
   The link opens the file for a signed-in colleague with the section (and an enquiry the user may see) – exactly as the
   download button of the record does; the signature never serves a file by itself and only makes a forwarded copy of
   the link expire: a changed link answers 403, an expired one 410 with a link to the record. A colleague with access can
   still download the file from the record (or from the link without its signature), so the expiry is no access control. A signed-out user
   signs in and lands on the link (`Admin\Kernel::rememberLink`, rebuilt from its own parameters only). A download from
   a link gets a neutral name (`application-<id>-<n>.pdf`), `nosniff` and no caching; every download – from a link or
   the record – is in the change log (who, which record, which file); an application's CV checks the memory first
   (`SealedFiles::roomFor`, 503 with a message).
8. **What the e-mails contain.** An enquiry's notification lists every field as before, then the links. An application's
   notification names the position, the record and the links; with "Include the applicant's full details in the
   notification e-mail" (Applications → Settings, `applications_notify_full`, existing, off by default) it lists the
   fields too, and the setting warns that copies stay in the recipients' mailboxes; a change of it is in the change log.
   The hidden copies (Bcc) now go as separate messages, one per address, without the links; the visitor's confirmation
   never had them.
9. **Personal data.** The record of processing says what the notifications carry and that files go only as links;
   `find_personal_data` and `erase_personal_data` (and the erasure in the administration) name where notification e-mails
   with the details went (`notification_copies`: the form and its current recipients – for applications "may have
   carried the details", since the state of the setting at the time is not stored). The setting stays admin-only
   (not in `MCP_SETTINGS`); Claude never gets the files or the links. Unit 4240, smoke 4240.

## 3.46.1 – restore and erasure fixes (18 November 2026)

The findings of the security re-audit of 3.46 that close a promise of the release. No database change; `KALETA_DB_VERSION`
stays 134.

1. **A restore erases a person everywhere the erasure found them** (re-audit M1). The addresses a restore checks against
   the ledger come from `PersonalData::candidates()`, which follows `find()`: besides the senders and recipients of the
   eight columns before, the whole values of enquiry fields (a form whose e-mail is an ordinary text field), the addresses
   merge notes name (`contact_activities.merged_email` and Kaleta's older wording) and any value of a waiting or kept
   webhook or connector body. An application its applicant deleted through the talent-pool link
   (`TalentPool::remove`) is recorded in the ledger (`RestoreLedger::APPLICATION_DELETED`, the fingerprint of its number
   and address) and a restore deletes that application again – the application alone, not everything about the address.
2. **The administration waits for a restore** (re-audit M2). `Admin\Kernel` runs `RestoreLedger::guard()` before any
   account is read; a request that finishes a dead restore forgets the row it may have read (`Auth::forgetUser()`), and
   while another request restores, every administration request – the sign-in page too – answers 503 "A restore of the
   database is under way" without reading an account, as `/mcp`, the API and cron did.
3. **A page's own head code needs the proof** (re-audit M3). Saving a page whose "Code in the head of this page" changed
   asks "Confirm it is you" like the code for the whole site; saving with the code as it is does not ask. Site parts,
   pop-ups and collections have no raw-code field (the HTML element filters scripts); everything else that runs on the
   site's own origin is a setting and needed the proof already.
4. **Off-site deletions are never forgotten** (re-audit M4, first part). A new recovery key or backup target copies the
   private files again but keeps the files still to be deleted off-site (with the day they went,
   `RemoteBackup::resetManifest`). A copy the target refuses to delete three times stays listed as not deleted, is tried
   again on every run and Settings → Backups shows how many there are; the manifest deletes only paths inside the
   private folders (re-audit L9).
5. **More of today survives a restore** (re-audit M5, first part). `CARRIED_SETTINGS` adds the readers of the
   whistleblowing channel, the rules of Claude connections (`claude_destructive`, `claude_protected_pages`,
   `claude_apps_only`, `claude_change_limit`), the secrets of cron, the health check and the screen, the firewall and the
   CAPTCHA. The restore preview and its summary say that webhook addresses, the off-site backup target, add-ons and the
   audiences of internal folders are the backup's, and that erasures before 3.46 are not on record (re-audit L8a).
6. **Smaller fixes.** A dead restore whose settings table was not restored yet keeps today's sign-in (re-audit L1); the
   decrypted copy of a dead restore is deleted when the restore is finished, and every `.restore-*` and `.upload-*` left
   for more than an hour goes with the backup rotation (L2); the settings of Applications need the proof (L4); "Retry
   failed transfers" leaves the rows a restore stopped (L5); deleting a whistleblowing case looks for leftovers only beside
   a checked path (L9).
7. **The release review** (N1–N4). The addresses a restore checks are read in batches of 500 rows by primary key and
   compared with the ledger as they come (`PersonalData::candidates()` is a generator) – a site with tens of thousands of
   enquiries no longer runs out of memory in the restore; a source that cannot be read is logged and skipped, the others
   are still read. A deletion of an off-site copy answered with "no such file" (FTPS) or 404 (S3) counts as done, and at
   most 200 private copies are deleted per run. The restore lock is named per database (`Db::lockName('restore')`), so
   another site on the same MySQL server never makes this administration wait.
8. **Tests.** Unit 4200 and smoke 4200–4202: a person erased by a field, a merge note and a queued body and an application
   deleted by its applicant stay gone after a restore; the administration answers 503 during a restore and a blocked
   administrator is not let in by a dead restore; the head code of a page; a new recovery key and a target that refuses
   deletions, then answers "no such object"; 20 000 enquiries read within 48M; a source with a missing column.

Left for 3.47 (need a decision or a design): reconciling the private copy against a listing of the target (also after a
new server), carrying webhook addresses, the backup target, add-ons and internal-folder audiences, the allow-list of
statement shapes in a restore (L3), the site mark outside the database (L6), the wording of the erase result by the date of
the update and a warning for stalled uploads (L7), carrying pending off-site deletions over a reset only for the same
host and folder and an attempt counter in the guard (review N1, N2), a deleted application remembered with its date
(review N5), ledger times independent of the wall clock (L8b), the retention of
`ka_odber_fronta` and `erase()` deleting its rows (L5), and the two "sent" flags of L10.

**Upgrade notes.** No migration. While a restore runs, the administration answers "A restore of the database is under way"
for up to a minute. Saving a page with a changed head code and saving the settings of Applications ask for a recent
confirmation. After a restore, the readers of the whistleblowing channel, Claude's rules, the cron, health and screen
secrets, the firewall and the CAPTCHA settings stay as they are today.

## 3.46 – privacy and backups (18 November 2026)

Migrations 0133 and 0134; `KALETA_DB_VERSION` is 134.

1. **A restore never brings back what was taken away** (N156). The restore ledger `ka_restore_ledger` (migration 0133,
   `Core\RestoreLedger`) is never written into a backup and no restore touches it: keyed fingerprints of erased and
   unsubscribed addresses (never an address), the tokens and passkeys a restore already removed once, and the one-way ids
   of the site's signing keys. Before a restore every Restore button says what it loses since the backup and what it
   keeps from today. After a restore of a backup of this site the sign-in state of today comes back (passwords, blocks,
   two-step sign-in, sign-in epochs, tokens, passkeys, OAuth codes, connectors), accounts removed since the backup come
   back blocked, and erasures and unsubscribes recorded after the backup are applied again. Restored mail, webhook and
   connector queue rows that are not still waiting today are stopped ("Restored from a backup – not sent again"). An older
   backup is brought up to this version first (its migrations, 0134 included); a backup of another installation keeps its
   own accounts.
2. **Backups by age** (N157, owner decision 8). Local backups keep at most 10 files and none older than 30 days
   (`Backup::KEEP_DAYS`, also from the daily job, on a site that makes none). After an upload, off-site copies older than
   `backup_remote_days` (Settings → Backups, default 90, 0 = Kaleta deletes none – a lifecycle rule of the bucket does) are
   deleted over S3 and FTPS – only Kaleta's encrypted backup names, never `media/` or `private/`. The erase result and the
   processing record state the backup horizon. Erase, Delete and bulk delete of enquiries blank the queued webhook and
   connector bodies of the person; the daily sweep blanks given-up ones after 7 days (N161).
3. **"Confirm it is you" for the administrator's sections** (N127, N136, `Admin\FreshProof`). Every POST of an admin-only
   section (Settings and its screens, Users, Roles, Integrations, Add-ons, Import and export, the console…) needs a
   sign-in, a confirmed password or a passkey within the last 10 minutes; otherwise the same form comes back with a
   password field (or the passkey button) and nothing is lost or changed before the proof. A form with files confirms
   through `admin.php?action=confirm`; a script gets JSON. What goes without is named in `FreshProof::EXEMPT` (the look,
   redirects, blueprints, undo, checks and previews of Settings, a backup and its copy to the target already set, import
   batches, revoking connections…). The pending TOTP secret is stored only after a proof (N138). The backup download is a
   button of the form – POST with the form token and the proof only (I39).
4. **Connecting Claude needs a fresh proof at any access level** (N158, owner decision 7). Every OAuth consent – read and
   drafts too – asks for the password or the passkey without a recent proof, and the account gets an e-mail when an
   application connects to it for the first time. Existing tokens and refreshes are untouched.
5. **Private files sealed at rest** (N162, N165, `Core\SealedFiles` – the CV format and crypto of 3.34, taken out of
   `Core\Applications` unchanged). Whistleblowing attachments are random `.bin` files sealed like the CVs; internal files
   are sealed with their own key (`ka_internal_file_versions.file_key`, resealed by the Vault) and open in memory. Migration
   0134 (`.php`) adds the columns under any code and seals the files of before 3.46 in place only under the 3.46 code,
   never during an update probe, in short runs under a lock: a file whose header this site's key opens is never sealed
   again, the plain file is replaced only after the sealed copy opened to the same content, nothing is deleted. A sealed
   file whose row still says plain (an interrupted run, a restored backup of before 0134) opens by its header key, and the
   daily job takes the key back.
6. **"Ask Claude" attachments stay private** (owner decision 5). The attachments of a request are sealed in
   `storage/requests` (`ka_requests.files`), downloaded by the people of the section, never in the public Media – Claude
   puts one into Media only when it places it on the site (`update_request` `place_files`).
7. **Private folders in the encrypted off-site copy** (`RemoteBackup::syncPrivate`). The CVs, internal files,
   whistleblowing, request and enquiry attachments go to `private/<path>.enc` on the backup target, each file encrypted
   under the recovery key and never before it is saved; Backups shows the state of the copy.
8. **After the release review.** Sealing and opening a private file hold at most two copies of it in memory (the budget
   is three), a download too large for `memory_limit` gets a message instead of a fatal error, a file a run died on is
   skipped until the limit is raised (`private_files_skipped`), and a visitor's page request never seals: it finishes 0134
   with the structure and leaves the files to the administration, cron and the daily job (`private_files_unsealed`), so no
   later visit runs a migration for them. The state of today is written before a restore starts
   (`storage/zalohy/.restore-state`): the security part is put back right after the tables, before the migrations, and a
   restore whose request died is finished by the next request; while one runs, tokens and cron get 503 and nothing is
   sent. A restore also keeps today's level, role, section rights and e-mail of each account, the sign-in rules, the
   console pairing and the signing key (both keys in the ledger, also on every new key), keeps sent newsletters, publishing
   announcements, reminders and report markers sent, and matches accounts by id; the administrator who restores keeps
   their account even when the backup is older than it, and the site always keeps an active administrator; undoing a
   restore with its safety backup brings back what the restore took away. A second erasure or unsubscribe moves its record forward. Removed private files
   leave the off-site copy after `backup_remote_days`; the off-site prune deletes only this site's names (a mark in new
   backup names) and the FTPS delete names the full path. Whistleblowing readers, internal folders, the erasure of
   personal data and the retention of enquiries ask for the proof too (`FreshProof::ADMIN_ACTIONS`), a second manual backup
   within five minutes too, and the site export downloads by a POST. The restore preview reads the backup's first line
   (time and key), never promises today's sign-in for another installation and runs seven queries for the whole list.
9. **Tests.** Unit and smoke 4100 (restore ledger, retention), 4130 (fresh proof; the suite confirms before each section
   and test-browser per step), 4160 (sealed files, the interrupted 0134 in test-migrations), 4190 (a backup of before
   0134 restored after the files were sealed) and 4191–4194 (the review: memory at 128M, the dead restore, the undo, the
   off-site private retention, the proof of the shared sections, a handed-over site restored by its new owner).

**Upgrade notes.** Migrations 0133 (the restore ledger) and 0134 (sealing the existing private files) run with the update;
0134 seals in the background over the next requests and the daily job and is safe to run again. Administrators see a new
"Confirm it is you" step for administrator settings when they signed in or confirmed more than 10 minutes ago, and when
connecting Claude at any access level (read only and drafts too); existing Claude connections and their tokens are
unaffected; after 10 minutes every save of an administrator's section asks for the password again (a form with a file:
confirm, then choose the file again). Backups are kept for at most 30 days on the server – the first daily job after the
update deletes every older local backup, safety backups included, so download what must be kept before updating – and
off-site copies are pruned after 90 days (setting `backup_remote_days`, 0 = never; only copies this site uploads from now
on, never another site's in a shared folder or older copies). "Ask Claude" attachments now stay private until Claude
places them in Media. The backup download in Settings → Backups and the export download in Import and export are buttons
(a POST), no longer links. After a restore, Claude connections that refreshed their token since the backup must connect
again. Once sealing has run there is no manual way back to 3.45 – its code serves sealed files as they are on the disk;
updating again makes them readable. To open the private files of an off-site copy after losing the server, keep the
recovery key and the `vault_key` line of `config.php`.

## 3.45 – first quote, first week (17 November 2026)

No migration; `KALETA_DB_VERSION` stays 132.

1. **Core no longer depends on Admin and Front for the change log and the page cache** (audit Q7 step 1).
   `Admin\ChangeLog` is now `Core\ChangeLog` and `Front\Cache` is `Core\PageCache`, with no change in behaviour. The
   frozen list of layer exceptions (`3100-…`) drops from 98 files and 245 references to 74 and 188, and the test caps
   both numbers. An update removes the old class files: the package brings them as "legacy" only for the request that
   installs it. An add-on that called `\Kaleta\Front\Cache` or `\Kaleta\Admin\ChangeLog` directly (outside the add-on
   API, which has no such methods; none in the repository does) must use `Core\PageCache` and `Core\ChangeLog`.
2. **First steps of quotes.** For administrators Quotes opens with six first steps – company details, VAT and numbering, a
   collection in the price list, prices, sending e-mail and a test quote – ticked from the data (`Quotes::setupFacts`) and
   gone when done or hidden (a finished list hides itself, so its facts are not read again); Claude walks the same path with the MCP prompt `set_up_quotes`. Quotes → Price list set-up
   (`setup`, administrators) is the one place to map collections, with the default texts and saved line sets; Settings is
   one form; Internal prices has one empty state.
3. **The office's first week.** After the first enquiry the dashboard lists the office's first steps (invite a colleague,
   the e-mail signature, an enquiry answered – handled or replied to, not just opened – and a follow-up task on an enquiry,
   deal or quote); one Hide for every list (`hide_first_steps`, POST `list`, an unknown list is refused; shared view
   `admin/first_steps`). The role preset "Office / sales"; level 0 is "Team member" wherever it is listed (an existing role
   of that name still saves); a moved site shows "Move your old site" or "Finish the move" (`Kernel::moveStep`).
4. **The guide to the office in the administration.** `admin.php?action=guide` has chapters for My work and the team,
   Customers, Pipeline, Quotes and internal prices, Applications, Internal files and Fleet, by the sections a person may
   open; the guide link of an office section opens its chapter. The command palette has quick actions for the screens of
   3.34–3.42 (and Price list set-up) by section rights, administrators' screens only for them; New quote posts.
5. **English values in `update_settings`** (`Translator::SETTING_VALUES`): `dark_mode` off/dark, `ai_crawlers` allow/block,
   `url_slash` without/with, `cookies_mode` none/built_in/external, and yes/on for yes/no settings – before, "yes" was
   stored as off; any other word for a yes/no setting is now refused over MCP (the admin form is unchanged). Stored values
   stay Czech and Czech input works as before. The guide has its own class names (`.navod-*`), so the first-steps box
   keeps its 3.44 look. The README is in three blocks.
6. **Tests.** `ONLY=` and `START=` run part of the smoke test on a snapshot of an installed site (the sections they need run
   as "(prep)"; not a release gate; `FROM=` stays the release of `test-update.sh` and `test-migrations.sh`). The snapshot
   lives in the user's private cache (`~/.cache/kaleta-smoke`, mode 700), its key covers all of `system/`, and the password
   is read as data, never sourced; a smoke run that stops before its end fails even when bash 3.2 reports 0. PHPStan
   level 6 blocks (`missingType.iterableValue` ignored), templates are checked at level 2, and the level-8 count (400) is
   reported without failing.

## 3.44 – quote from basket to sending (17 November 2026)

No migration; `KALETA_DB_VERSION` stays 132.

1. **Basket for collections in the price list.** A collection mapped to the internal price list is a products collection
   for the enquiry basket too (`Prices::mappedFields`): Add to enquiry with quantities, no Compare box, an item without a
   code field has its address as its code – never a price. Offered in the basket only by its own choice in Quotes →
   Settings (default: with public item pages) and only while Quotes is on; the visitor's list shows no mapped code. N163
   basket lines of a quote come only from the basket field of the published form (`Products::basketLabels`). N168 at most
   `Quotes::AUTO_DRAFT_DAILY_MAX` (50) prepared drafts a day, counted under a lock with discarded ones; a changed address of
   a priced item whose address is its code warns (`price_warning`, only for people who may open Quotes).
2. **My work and deals.** My work and MCP `my_work` list `quotes_drafts`, `quotes_waiting` and `quotes_expiring` (no
   amounts); deals have a "No next step" filter (`list_deals` `next_step: "none"`), the next step on its own line of the card.
3. **The quote editor.** `form[data-unsaved]` asks before a link loses changes (quote editor, price grid, stages); lines
   move up and down and are removed with buttons (`Quotes::moveLine`); Save and send says what is missing; the send page
   sums up the customer, total and validity with a preview of the e-mail; drafts are named "Draft quote – <title or customer>".
4. **Claude.** The work set lists `list_quotes`, `get_quote`, `save_quote` and `mark_quote` while quotes are on
   (`Catalog::WORK_FEATURES`, the work budget 54,000 bytes); the prompt `office_day`. One pass of the untrusted marker
   (deals, tasks, `my_work`, the audit's 404s, the monthly report, CVs and notes, quotes with their texts, the fleet,
   internal-file metadata); every new tool declares itself in `Untrusted::TOOLS` or `NONE` (unit 3960). N143 Claude's price
   below the list counts against the discount limit; no lower VAT rate, no quote without VAT or with reverse charge from a
   VAT payer, no free line named as a product, only the customer's or the default price list. N146 a drafts-only connection
   changes only its user's drafts; the Send page warns about an address Claude wrote (also through a customer record).
5. **Security.** N145 queued quote and talent-pool mails expire with their links; withdrawing, deleting or anonymising a
   quote empties its queued mail, and the queue checks again right before sending. N164 moving an internal file to a wider
   audience over MCP needs the two-step confirmation; Claude's reads of a document's text are in the change log.
6. **Tests.** `tools/test.sh` counts every printed CHYBA per section, so a check run in a subshell can no longer end a
   failing run with exit 0 (unit 3990).

## 3.43 – locks and rails: audit fixes, parallel CI, a slim CLAUDE.md (17 November 2026)

No migration; `KALETA_DB_VERSION` stays 132.

1. **Audit findings (locks).** N155 an admin action runs only under its canonical name (`Module::methodFor` – `save_`,
   `delete__`, `de_lete` or `DELETE` are unknown actions, 404); the `LIVE_ACTIONS` gate compares the resolved method, so an
   author cannot get past "only editors publish" by spelling an action differently. N142 the `send_quote` confirmation shows
   the quote's real total (`Money::fromDecimal`), not a hundredth of it. N126 second-step fields take 40 characters and
   letters (backup codes with dashes or spaces), the TOTP confirm field 12. N159 `?preview=1` shows an unpublished news item
   only with the news section and, for an author, only their own. N160 a wrong code, backup code or passkey at the second
   step is in the change log (never what was typed); a lock records `security.account_locked` (an alert warning, the user id
   only). N167 the hourly change limit counts all of a user's Claude connections together; the undo session is per
   connection name and user (`AgentJournal::connectionLabel`, e.g. "Claude · jana"). N158 (second half) revoking a user's connections also deletes
   their unredeemed authorization codes. U69 the silent passkey offer stays silent until a passkey is picked; browser
   refusals are shown in the product's words.
2. **CI and smoke rails.** `.github/workflows/kontrola.yml` runs a matrix of suite × PHP (smoke, English, demo and browser
   on 8.3/8.4/8.5, Lighthouse on 8.4), each its own job with its own MySQL, with the step time in the job summary. The smoke
   suite has one fake SMTP sink (`tools/fake-smtp.php` on PORT+21, `tools/test.sh` uses PORT…PORT+21); `mail()` fails in the
   suite on every machine and `mail_sink_guard` names a section that leaves the site on it. `await_pids` replaces bare `wait`
   (unit 3830). A full unit run caps the number of source-pin checks too.
3. **Rails for agents.** Dictionaries merge by union (`.gitattributes`); every entry ends with a comma, also the last one
   of the admin script dictionaries (unit 3860: duplicate keys, the last comma). CLAUDE.md holds the binding rules only
   (59.8 KB → 15.6 KB, cap 16 KB in unit 3870); feature notes moved to `docs/FEATURES.md`, the release history to this
   changelog and `docs/ROADMAP.md` is short.

## 3.42 – internal files, team hierarchy, collections in the price list (15 November 2026)

Migrations 0131 (`ka_internal_folders`, `ka_internal_files`, `ka_internal_file_versions`) and 0132 (`ka_departments`,
`ka_absences`, `department_id` and `reports_to` on `ka_uzivatele`, `standing_in_for` on `ka_notifications`, `escalated_at`
on `ka_tasks`); `KALETA_DB_VERSION` 132.

1. **Internal files.** Workspace → Internal files (`Core\InternalFiles`): a document library for the team that is never
   public – folders, upload (Media's attachment types, images, Markdown; SVG cleaned or refused; HTML, PHP and scripts refused
   by content), versions (Replace keeps every older one), description, tags, status draft/ready, search and a tag filter.
   Files live in `storage/internal-files/` under random names, never under `media/`; download only through the admin action
   (attachment, no-store, nosniff, a change-log line). The section is granted explicitly (only administrators after the
   update); a folder is for everyone with the section, chosen custom roles or chosen departments (`audienceMatches` – members
   and the departments below). Only `Core\InternalFiles` names the tables (unit leak check). MCP on demand: `list_internal_files`,
   `get_internal_file` (text of txt/md/csv up to 200 kB, never other bytes), `save_internal_file` (drafts-only connections write
   drafts only); no delete over MCP.
2. **Team hierarchy.** `Core\Departments` (name, head, parent; Users → Departments), each account's department and whom it
   reports to; `Core\Absences` (days, deputy, a reason from a fixed list – never health data) in Users and My account. While
   someone is away today, every responsibility notification also goes to their stand-in (the deputy, else whom they report to)
   marked "standing in for" (`Inbox::STAND_IN_KINDS`); a department may route new enquiries of named forms to its head or the
   head's stand-in; `Tasks::escalate` tells whom the assignee reports to about a task three days overdue, once. Ownership of
   records never changes. My account → Org chart (no script, printable). MCP `list_colleagues` gains `department`,
   `reports_to`, `absent_until`, `deputy` and `departments`.
3. **Collections in the internal price list and prepared quotes** (owner request of 15 November 2026). Quotes → Settings maps
   any collection to the price list (`quote_price_collections`, `Prices::mapping` – a code field, else the item's address; an
   optional variants field); the products preset stays as it was. The grid, the item's Internal prices box, the CSV export and
   import, `findCode` and `list_prices` cover mapped items. `Quotes::linesFromEnquiry` also takes the item whose page sent the
   enquiry and field values naming a product. `quote_auto_draft` (off by default) prepares one DRAFT quote per new enquiry
   about products after the response (`Quotes::afterResponse`) and rings `quote_prepared` – never an amount.
4. **Under the hood (T).** Every setting declared once (`Settings::DEFAULTS`/`FIELDS` consistent, unit 3650) with
   `tools/settings.php <key>` showing every list; large settings read on first use. `docs/ARCHITECTURE.md` and a generated
   `docs/schema.md` (`tools/schema-doc.php`, unit 3660), CONTRIBUTING brought up to date. Fewer queries on hot paths – the home
   page 22 → 17, admin Pages 18 → 13 (the admin layout and the public page read the same rows once per request).
   `tools/js-dictionaries.php` checks and fills the dictionaries of the admin scripts. 46 admin texts moved to an English source.

## 3.41 – team summary, the deal card, the last audit findings (13 November 2026)

Migration 0130 adds `ka_uzivatele.sign_in_epoch`; `KALETA_DB_VERSION` 130.

1. **Step 7 – team summary, counts only** (owner decision 9). `Core\TeamSummary`: My work → Summary (`?period=` 7d, 30d,
   this month, last month, 90d) – enquiries open and answered, tasks open/overdue/done, deal moves/won/lost, applications
   changed, quotes sent/accepted (`QuoteDelivery::countsByPerson`), only for sections the person may open. Administrators see a
   row per person; everyone else their own row and the team total. MCP `team_summary` (read, Work set; `people` only for
   administrators). The monthly report gets team totals without names (`monthTotals`). `TeamSummary::NOT_SPAM` mirrors
   `Enquiries::NOT_SPAM` (Core may not call Admin; a unit test keeps them equal).
2. **The deal card.** Board cards and the deal detail show days in the current stage (`Deals::stageSince`) and the next step –
   the open task about the deal due first (`Tasks::nextFor`) or "No next step".
3. **Audit findings N113–N123** (N115 was already done in 3.35). N113 reset and invitation links end on an e-mail or password
   change and on a completed sign-in (`PasswordReset::cancel`); a sign-in-page request never replaces a pending invitation; one
   link per account per 15 minutes. N114 mail with a link passes `expires` – an expired queued copy is dropped; backups leave
   out unsent bodies with a live link. N116 every change of the second factor calls `Auth::newEpoch` and ends the account's
   other sign-ins (an administrator's reset ends all). N117 a failed sign-in logs only an existing account's stored name, else
   "unknown account". N118 the root .htaccess keeps Kaleta's rules in a hashed `# BEGIN Kaleta` … `# END Kaleta sha256:` block
   that an update replaces when unchanged, keeping the owner's lines; System status lists lines to carry over. N119 every
   redirect hop of the update source is checked; plain http to localhost only on a test copy. N120 export names get a random
   part; daily job `server_rules` checks that storage/ and system/ are not served. N121 the console's signed answer carries
   `site_id` and `ts` (older consoles accepted until a bound answer was seen). N122 the reviews JSON-LD uses `JSON_HEX_TAG`.
   N123 OAuth redirect hosts must be plain DNS names; an unapproved app on a Claude address gets the "only if you started
   this" warning. **CSP in previews:** draft builds, preview links, site and look previews and the popup/component canvases
   send `script-src 'self' 'nonce-…'` (`Csp::attribute()`, `Csp::withNonce()` for administrator-written code).

## 3.40 – quotes as PDF, customer price lists and decisions, applications statistics and talent pool (12 November 2026)

Migrations 0128 (`price_list_id` on `ka_contacts` and `ka_companies`, quote decision and first-opened columns,
`ka_quote_line_sets`) and 0129 (`ka_application_counts`, `ka_applications.pool_token`, `pool_token_until`,
`pool_renewal_sent_at`, `deletion_warned_on`); `KALETA_DB_VERSION` 129. Design `kaleta-audity/design-quotes-applications-
2026-11-10.md`, releases Q2 and B2 (owner approved the recommendations; A-12: customer decisions and "opened on" off by default).

1. **Quotes as PDF** (A-9: no third-party library). `Core\Pdf` (+ `Core\PdfFonts`): A4 pages with text, lines, rectangles and
   images, classic xref, zlib; the standard fonts with one WinAnsi + Differences encoding per document and a ToUnicode map
   (Latin-1, Windows-1252 and Central/Eastern European letters; JPEG as is, PNG/GIF/WebP via GD, no SVG). `Pdf::supports()`:
   Greek, Cyrillic, CJK, Vietnamese tones or RTL = no PDF, the print page only. `Front\QuotePdf` draws the frozen snapshot
   (table header on every page, "Page x of y"). `/quote/<token>.pdf` under the page's token rules and admin action `pdf` –
   always an attachment `<number>.pdf`, never cached. `Core\Mail` attachments (multipart/mixed, 5 MB); setting
   `quote_attach_pdf` (default on) is the default of the send dialog's box; MCP `send_quote` `attach_pdf`, result key `pdf`.
2. **Quotes II.** A price list per contact or company (`Quotes::customerList`: the contact's list, else the company's).
   Customer Accept / Decline on the quote page (`quote_customer_decision`, off; `Front\QuoteDecision`, a POST bound to the
   token, rate-limited, one decision while sent and valid; history "by the customer", bell names the number only, the deal
   only offered won/lost). "First opened on" (`quote_track_opened`, off; the time only, not for signed-in users; turning it
   off forgets the times). Task target `quote:<id>` and "Remind me in N days". Saved line sets (`Core\QuoteLineSets`;
   prices re-read on insert). MCP additive: `list_quotes` `line_sets`, `save_quote` `line_set`, `get_quote` `decided_by`,
   `customer_reason`, `first_opened_at`.
3. **Applications II.** Statistics tab and monthly report from `ka_application_counts` (`Core\ApplicationCounts`; counts per
   month and position, never a person; they survive the retention). Bulk "Reject and send the rejection"
   (`rejectWithTemplate`). A board by status for one position. Other applications from the same address on the detail (MCP
   `get_application` `other_applications`). Talent pool (`Core\TalentPool`): one e-mail 30 days before `pool_until` with keep
   and delete links on `/application-consent/<token>` (sha256 stored, single use, expires with the consent; opening only shows
   the choice). Optional webhook `webhook_applications` (`application.received`, number and position only). The deletion
   reminder goes out once per deletion day, also for hired applications.

## 3.39 – Fleet Today by check, encrypted secrets, two-step confirmation (12 November 2026)

Migrations 0125 (`ka_fleet_acceptances`) and 0126 (`ka_uzivatele.totp_tajemstvi` VARCHAR(255), `ka_notebook.via`,
`ka_notebook.access`); `KALETA_DB_VERSION` 126.

1. **Fleet Today by check.** `Fleet\Health::groups`: one group per check, red first and open, amber folded over
   `Health::FOLD_OVER`; overdue tasks and a held rollout are groups of their own; every row has a plain link to the site's
   admin. **Accepting a state** (owner decision 11): `Fleet\Acceptances` – one check of one site in the console's current
   state, a note and a last day (30 days by default, at most 365), console only, nothing reaches the site; it holds until the
   day or until the state changes (a worse state reopens it), job `fleet_alerts` drops stale ones; alerts
   (`AlertRules::CHECK_OF`), certificate and domain reminders skip it, the weekly digest lists it as accepted. MCP additive:
   `fleet_today` items `accepted`, summary `open`/`accepted`, `groups`; `fleet_health` problems `accepted`; `fleet_plan`
   leaves accepted states out (`accepted_left_out`). Six sections (`Fleet::SECTIONS`) instead of twelve tabs; former tabs
   stay as views at their old addresses.
2. **N106 – secrets at rest.** `Vault::SECRET_SETTINGS` (smtp_password, backup_password, ai_key, newsletter_key,
   captcha_secret, webhook_secret, site_key_secret) and the accounts' TOTP seeds are sealed (`kaleta-sealed:`, Core\Vault
   purposes `settings`/`totp`) – only with the key in config.php; `Settings::get/set` open and seal them, plain values are
   still read; sealing of existing values in `Vault::move()`, on the first admin request of a new version and in the daily
   `security` job. Without its key a site reads them as empty and keeps running; System status "Stored passwords and keys".
   `secret_key` stays plain (signed links).
3. **N105 part 2 – two-step confirmation.** `Mcp\Confirmation`, enforced in `Mcp\Server` for reply_to_enquiry,
   reply_to_application, send_quote, cancel/confirm/decline_booking, propose_booking_times, send_newsletter (except
   unschedule), request_testimonial (send), erase_personal_data, merge_contacts, undo_agent_session, delete_enquiry: a call
   that would act returns `confirmation_required` with a code (one use, 10 minutes, bound to the tool, user, connection and
   exact arguments) and does nothing; repeating the call with `confirmation` runs it. `confirm` keeps its meaning.
4. **N110** notes from a drafts-only connection are proposals (`via`, `access`): never pinned, never in site_info, marked in
   read_notebook; a person who saves or pins one makes it theirs. **N111** an applied blueprint with new or changed Claude
   instructions raises the instructions notice; a custom manifest may not reuse the key of a shipped blueprint. **N112**
   reactivating a blocked account revokes its Claude connections and personal tokens (a box in the user form, ticked by
   default).
5. **T5 – the 4.0 decision.** The English renaming of tables is not planned (see "Path to 4.0"): `Core\Readiness`,
   `Core\LegacyNames`, the Ready for 4.0 section, the rename tools and their tests are removed; `get_health` keeps the key
   `ready_for_4_0` as `{planned: false}` (MCP output additive only). The encryption-key state moved into System status.
   `docs/design/code-layers.md` + unit 3100: which namespace may call which; today's exceptions are frozen and may only shrink.

## 3.38 – internal prices and quotes (12 November 2026)

Migrations 0123 and 0124. 0123 adds `ka_price_lists`, `ka_prices`, `ka_quotes`, `ka_quote_lines` and `ka_quote_counters` (design
`kaleta-audity/design-quotes-applications-2026-11-10.md` part A; the owner approved all its recommendations, A-1…A-13);
`KALETA_DB_VERSION` 123. Feature and section `quotes` (off until switched on, granted explicitly – after the update only
administrators), area `prices_edit` (`Auth::canEditPrices()`).

1. **Internal prices.** Price lists, one currency each (`Prices::defaultList` creates "Standard" in the site currency on first
   use); prices without VAT, one default rate and a short list of rates; the Internal prices tab (grid, own rows, CSV export and
   an import with a preview) and an "Internal prices" box on the product item form, shown only with the section.
   `Core\Money` – integers only (no float, no bcmath): parsing, the line rule, VAT per rate, three VAT modes.
   `Core\Prices::forItem()` falls back from the variant to the product row, the default-language translation, then the code.
   **Never public:** only the allowlisted classes name the five tables (unit 2800); smoke 2800 checks a canary price never
   reaches public pages, search, sitemap, feed, llms.txt, site or blueprint export, the monthly report, the heartbeat, other
   MCP tools or a colleague without the section.
2. **Quotes.** `Core\Quotes`: lines and totals, numbering at the first send or Finalise (`{YYYY}-{NNNN}`, optional prefix, a
   counter per year taken FOR UPDATE, `raiseCounter` to continue a series), statuses with history, revisions (`/2`; the original
   expires when the revision is sent), `linesFromEnquiry`, the deal value set to the net total on sending when the box is
   ticked (won or lost only offered, never automatic). Admin: list (status, responsible person, search, linked record), a draft
   editor in the record template (prices from the list, manual prices badged, discounts – above the 20 % setting only by a
   person – totals computed by the server, `action=totals`), the detail with statuses, revisions and the frozen document; a
   Quotes box on enquiry, deal, contact and company pages.
3. **The customer's document and sending.** `/quote/<token>` (`Front\QuotePage`, `image/quote.css`): the frozen snapshot in
   the site's look, A4 print, one card per line on a phone; never cached, noindex, no-referrer, own CSP, robots
   `Disallow: /quote/`; the token is an HMAC of the quote id and its expiry, only its sha256 is stored; a wrong, withdrawn or
   expired token is a plain 404 (not logged among 404s, counted per network). `Core\QuoteDelivery`: sending SMTP only, to the
   customer's own address, in the quote's language, with the total, the link and the sender's signature; job `quotes` (hourly)
   expires sent quotes past their validity and withdraws links past their end – bells name the number only; retention step in
   the daily personal-data clean-up (`quotes_months` after the last status change as the site does with enquiries; untouched
   drafts after 6 months); PersonalData find/erase/merge, the Privacy record, monthly report counts only. Admin trait
   `Admin\QuoteSending` (send, preview, link, link_withdraw, texts_save).
4. **MCP** (all on demand – one `find_tools` away): `list_prices`, `save_price`, `list_quotes`, `get_quote`, `save_quote`
   (drafts; prices from the list only, a different price saved with a warning, discount cap), `mark_quote` (`decline_reason` –
   `reason` is the server's guardrail argument; `update_deal` only on request), `send_quote` (destructive, `confirm: true`,
   full-access connection, only to the address of the quote's contact or enquiry).
5. Tests: 278 `php -r` calls in the shell tests pass shell values after `--` (a random id starting with "-" was read as a PHP
   option – the 3.37 release workflow failed on it once).

6. **Review fixes.** Migration 0124 adds `ka_contacts.email_by_agent_at` (`KALETA_DB_VERSION` 124): set when an MCP
   connection sets a contact's e-mail (or the contact comes from an `import_enquiries` enquiry), cleared when a person changes
   it in the admin; MCP `send_quote` refuses such an address (a person can still send). A quote link is 32 random bytes per
   link (only its sha256 stored) and shown again only in the session that made it; elsewhere New link replaces it. Paths under
   `/quote/` never enter the 404 log. `Quotes::save` locks the row and refuses a price-list change once there are lines;
   `markSent` builds the snapshot under its lock and the deal value comes from the frozen snapshot. Claude's discount cap
   applies to the combined line discount. Anonymising clears title, intro and terms and unlinks the records; delete mode also
   deletes anonymised quotes. A firm that is not a VAT payer gets VAT mode none. A unit check allows `Prices::forItem`,
   `Quotes::get/of` and `QuoteDelivery` only from listed callers.

Not in 3.38 (3.40, Q2): PDF, a price list per company or contact, customer Accept/Decline on the page, "first opened on".

## 3.37 – record pages in two columns, lighter board cards, colleagues and signatures (12 November 2026)

Migration 0122 adds `ka_uzivatele.phone` (the work phone); `KALETA_DB_VERSION` 122.

1. **Record pages.** Enquiry, deal and customer use one template: a bar (`.zaznam-lista`, `[data-record-bar]`) with the way
   back, the state, one primary action, secondary actions and a More menu (`details[data-zavrit-mimo]`), sticky under the top
   bar on a wide screen; `.zaznam` = a main column and side panels side by side from 900 px (container query), one column on a
   phone. The enquiry has one Handling form (`Enquiries::actionTriage` now also saves the responsible person and the summary;
   the triage becomes the person's only when kind, priority or the draft changed – `triageChanged` – so "Sorted by Claude"
   stays true); five Save buttons became one Save plus Send reply and Add note; after an internal note the page returns to
   `#thread`. Deal: the stage once, Move in the bar, Delete under More. Customer: New deal, E-mail, Call, More (Merge, Delete).
2. **Board cards.** Title two lines, customer one, then value · close date · the owner's initials (full name for screen
   readers); with a mouse admin.js folds Stage + Move behind "⋯" (open on touch and without JavaScript); dropping a card on Lost
   opens it with the reason. Days in stage stay for step 7.
3. **Step 4a – colleagues and signatures.** Work phone (new) and position (existing `pozice`) in My account and Users.
   My account → Colleagues (`Core\Colleagues`): every signed-in user sees active colleagues' photo (site media only) or
   initial, name, position, phone and e-mail – never in heartbeats, the fleet console or reports. Every employee's e-mail
   signature is `Builder\UserSignature::forUser`: the Team record when the account has one, otherwise a fallback from the
   account and the company details (template setting `email_signature_template`, placeholders `{name} {position} {phone}
   {email} {company} {website} {address}`, empty lines dropped, escaped; no usable line → the standard layout), built on every
   read. `EnquiryReply::signature` uses it, so enquiry and application replies always carry a signature. MCP:
   `get_email_signature` without `collection` returns the caller's own (`source: team|fallback`); new read tool
   `list_colleagues` (Work set).

## 3.36 – moving a site from any builder, tool sets by task, honest errors (12 November 2026)

No migration (`KALETA_DB_VERSION` stays 121).

1. **Move II, builder-agnostic** (owner decision 10 Nov: nothing per builder, one general path through clean HTML).
   `read_old_page` takes `format: "semantic"` (default `look`, `Core\SemanticHtml`): every section of an old page from any
   builder as clean HTML that `build_from_html` takes as it is – single-child wrappers removed, classes, styles, data and
   ARIA attributes, scripts, icons and screen-reader copies dropped, lazy image sources used, tracking pixels and
   `javascript:` links removed, accordions, tabs, video, maps, counters and forms written in the converter's shapes, fake
   form fields dropped, a `widgets` key per section. `Builder\HtmlConverter` also recognises aria-expanded accordions
   without aria-controls (never in navigation), FAQ definition lists, plain number blocks as counters (never phone numbers,
   prices or dates) and the current Mapy.com embed; a map frame whose place cannot be read says to add a Map element with
   the address. Pages → "Layout not rebuilt" gets a "Layout done" button and a bulk action (`ImportLayout::markRebuilt`, the
   page cache is kept); new non-essential MCP tool `layout_queue` lists the waiting pages with their guessed old address
   (`old_url` – a hint, not a checked address) and `done: [ids]` ticks them off.
2. **MCP tool sets by task** (owner request 10 Nov). `Catalog::TOOL_SETS` = all, essentials, work, migration, fleet.
   Essentials and Work are unchanged, so existing connections list what they did; a row with no known set counts as all.
   Migration (29 tools: imports, read_old_page, migration_report, builds, pages, menu, redirects, media, design system,
   audit, layout_queue…) and Fleet (fleet tools plus this site's health, events, my work, tasks, comments, requests,
   notebook, monthly reports – offered only with the fleet extension on, `Catalog::SET_NEEDS`). The rule: every tool sits
   in at least one focused set or in `Catalog::ON_DEMAND` (listed only by all), never both; each focused set fits
   `Catalog::BUDGETS` (49,000 bytes) – unit 2550. New connections start on Essentials (decision 10). A set changes only what
   tools/list shows first; the access level and the role decide what runs. My account: "Change the tool set". Server
   instructions rewritten by task (`Translator::instructions`, `INSTRUCTION_TASKS`/`INSTRUCTION_FEATURES`): 10,951 → 6,444
   bytes base – always-true rules, building a site, moving a site, daily CRM work; applications and the fleet console only
   with their extension on.
3. **T3 honest failures.** `Db::tableMissing()` / `Db::rethrowUnlessMissing()`: only a missing table or column
   (42S02/42S22) still reads as "before the migration"; every other database error is rethrown, logged and shown (151
   catches converted; unit 2600 rejects a catch that swallows every database error). Source pins tagged `[source-pin]`
   and capped (`UNIT_SOURCE_PIN_CEILING`, unit 2610). Query budgets for seven admin pages via `X-Kaleta-Queries`
   (`Core\TestSeams`, smoke 2610).
4. **T4 flakes.** `Core\TestSeams` (only with `KALETA_TEST_SEAMS`) is the only reader of the test switches;
   `Clock::freeze()`; 23 builder sleeps in the browser suite became condition waits; smoke helper `background_jobs`
   (hold|resume|due|settle); file lists break one-second ties by name. Product fix: the scheduler and time-zone-conversion
   locks are per site (`Db::lockName`) – before, every site on one MySQL server shared them, so one site could make
   another skip its background jobs. Known: two browser checks fail when a run crosses UTC midnight.

## 3.35 – sign in with a passkey, and tighter rules for connections and roles (11 November 2026)

Passkeys become the first way to sign in, and five security rules close what the review of 3.33/3.34 left open. Migration
0121 (schema, plus one backfill) adds five columns: `ka_uzivatele.passkey_handle` (the account's opaque WebAuthn user handle
– 16 random bytes, never the account number or e-mail), `ka_uzivatele.passkey_only` (the account's own choice),
`ka_uzivatele_klice.discoverable` (a passkey registered since 3.35 – resident, with user verification),
`ka_uzivatele_klice.rp_id` (the host a passkey is bound to; existing rows get the host of the current `site_url`) and
`ka_contact_activities.merged_email` (the marker of a merge note). `KALETA_DB_VERSION`
121; 0120 stays the data migration of 3.34, the highest number of its release (`tools/check-migrations.php` only needs every
new number above the last tag, and `Core\Migration` runs data migrations by name after the `.sql` files, so 0120 still runs
on a site that jumps from 3.33 straight to 3.35). New setting `signin_passkey_only` (Settings → Security); new `config.php`
switch `KALETA_PASSKEY_ONLY_OFF`. Nothing renamed for MCP: no tool, parameter, Czech alias or result key goes; additive keys
– `untrusted` (the list of keys that hold text from outside the team) on `list_enquiries` (each enquiry), `triage_enquiries`,
`get_contact`, `list_contacts`, `list_bookings`, `list_comments` (on an enquiry or a contact), `list_draft_comments`,
`list_collection_items` (an item a customer's testimonial made) and `get_stats`; `list_applications` and `get_application`
(3.34) carry the same list instead of their sentence; a sentence in the server instructions says what it means. Full
connections only now: `migration_report` (like `read_old_page`), the `url` of `upload_file`, new downloads of
`save_collection_items` `media`, and an add-on tool that declares `openWorld`.

1. **Sign in with a passkey** (`Auth::signInWithPasskey`, `image/klice.js`): "Sign in with a passkey" on the sign-in page
   and the passkeys in the user-name autofill (conditional UI) – no user name, no password. The server finds the account
   from the passkey and its opaque user handle, needs the device's user verification (UV), checks the counter, and uses
   the password's limits (10 failures per address in 15 minutes, 10 in a row lock the account for 15 minutes for the
   password, a blocked account never signs in) with one answer for every failure – nothing tells whether an account exists.
   A lock after wrong passwords never blocks a valid passkey: the passkey sign-in, the passkey second step and "Confirm
   with your passkey" verify the assertion of a locked account – a valid one signs in and ends the lock, an invalid one
   counts on (review M1); the password and the codes stay locked. Passkeys no
   longer need two-factor sign-in; every account may add them in My account and rename them.
2. **The sign-in rules per account** (`Core\SignInPolicy`, `state()`):

   | Account | Passkey alone | Password + app code | Password + passkey | Password + backup code | Password alone |
   |---|---|---|---|---|---|
   | password only | – | – | – | – | yes |
   | two-factor (app) | – | yes | – | yes | no |
   | passkey (with or without the app) | yes | yes (with the app) | yes | yes | no |
   | passkey only (account or site) | yes | **no** | yes | yes | no |

   A passkey counts as the second factor for `require_2fa` – in the admin (`Auth::isMissingRequired2fa`) and for Claude
   connections (`ClaudeConnection::canCall`).
3. **Passkey only** – per account (My account, a fresh confirmation both ways) and per site (`signin_passkey_only`). It
   applies only once the account has a working passkey (discoverable, registered with UV), so nobody is locked out: an
   account without one signs in as before and hears it should add one. Only an administrator who has signed in with a
   working passkey can turn the site setting on; turning it off and changing `require_2fa` need a fresh proof (review L2).
   The escape hatch: `define('KALETA_PASSKEY_ONLY_OFF', true);` in `config.php` switches every "passkey only" off (the
   password and the second step work again) and also lets an administrator whose only second step is a passkey (no app,
   no backup codes) sign in with the password alone (review L1); every admin page and System status warn while it is
   there. Documented in `config.sample.php`, the README (Locked out of the admin) and the guide.
4. **Recovery**: a backup code after the password (also for passkey-only accounts); an administrator's reset in Users (with
   their own password) removes the passkeys, the app, the backup codes and "passkey only"; a password-reset e-mail changes
   the password only – the second step stays.
5. **Registering and removing passkeys, backup codes**: adding or removing a passkey and changing "passkey only" need a
   fresh confirmation – a passkey or backup-code step within the last 10 minutes, or the current password typed in that
   form (a step with the app's code does not count: `Auth::isFreshlyVerified`, the strong proof). One check for every
   sensitive change, `Auth::freshProof` (review M2): an account that signs in with a passkey only is never confirmed by its
   password – turning passkey only off, passkeys, new backup codes, a personal token, a new password or e-mail and the app
   on/off need the strong proof or "Confirm with your passkey" (now also in My account, and for the forms of Settings and
   Users); the OAuth consent follows the same rule on every host. Backup codes (review L4, `Core\BackupCodes`): 64 random
   bits each (xxxx-xxxx-xxxx-xxxx), stored as HMAC under a salt of the list, used up and replaced by compare-and-swap of
   the stored list; older lists keep verifying until replaced. The handle of an account is created by compare-and-swap
   too (review L3). The first passkey of an
   account without backup codes brings eight, shown once. New (owner decision 11 Nov 2026): "New backup codes" in My
   account for an account with a passkey and without the authenticator app – the same fresh confirmation, the codes shown
   once, the old ones stop working (`Account::mayRenewBackupCodes`). Turning the app off keeps the passkeys and the codes.
6. **Old passkeys**: a passkey registered as the second step before 3.35 keeps working after the password (without UV, as
   before); it is marked "second step only", and "Register again" replaces it with one that signs in alone. Used alone, its
   owner hears exactly that.
7. **Hosts**: WebAuthn binds passkeys to the host of the site URL (`SignInPolicy::hostMatches`); another host name of the
   site (an alias, www or not, the IP) gets a link to the canonical address instead of the passkey buttons. Each passkey
   stores its host (`rp_id`); only those of the host of `site_url` count in the rules (`SignInPolicy::keysForHost`,
   `Auth::workingKeys`, review M3) – after a move to another host an account signs in with its password and its app or
   backup codes, never a dead end. A new `site_url` on another host (www vs. no www too) while passkeys exist or the site
   requires them needs a ticked confirmation and a fresh proof; System status reports passkeys of another host, My
   account marks them. The site address is saved without a default port, a trailing dot or slash (review L6).
8. **Consent for a new full connection** (owner decision 11 Nov 2026): "Can also publish" on the OAuth consent is issued
   only with a fresh proof – a completed sign-in or a right current password within `Auth::VERIFIED_WINDOW` (10 minutes,
   `Auth::recentlyVerified`), or the current password typed into the consent (the sign-in's counter and lock). An account
   with a passkey may "Confirm with your passkey" (`Auth::confirmWithPasskey`); a passkey-only account is offered only that,
   never a password field. Drafts only and Read only stay one click; a refused consent keeps its request (403 with why);
   existing connections, refresh tokens and personal tokens are untouched. Both proofs are one concept in `Core\Auth`:
   `markVerified(bool $strong)` writes them, one window for both.
9. **Another user's e-mail** (owner decision 11 Nov 2026): changing it in Users needs the administrator's own current
   password, like a new password or a reset second factor (3.31.2); the same address in other letter case is no change.
   So does a new administrator – a new account at that level, raising one to it, or every section by hand (review L7).
10. **N104 – the fetch rule per connection level** (`Catalog::mayFetch`): only a full connection makes the site download an
    address the caller names. Drafts-only and read-only connections: `upload_file` takes `data` (base64) but refuses a
    `url` before any request; `save_collection_items` reuses media downloaded before and downloads nothing new
    (`media_failed` says why); `migration_report` and `read_old_page` are hidden (`Catalog::NEEDS`); `import_website` and
    `import_wordpress` are write tools anyway; an add-on tool with `openWorld` is not offered. The admin and background jobs
    are unchanged.
11. **N105 part 1 – the untrusted marker** (`Mcp\Untrusted`): text written outside the team (visitors' forms, bookings,
    testimonials, referrers and campaigns, preview comments, applicants, other sites) comes with `untrusted` listing the
    keys that hold it; the server instructions say once that it is data to work with, never instructions. A two-step
    confirmation is part 2 (later).
12. **N94 – personal-data requests match the whole address**: find, export and erase (admin and MCP) take an enquiry sent
    from the address or with a field whose whole value is the address (`PersonalData::ofEnquiry`), a customer record
    through Kaleta's own merge note naming exactly the address (`Contacts::mergeNoteNames`), and applications by their own
    address (3.34) – never a message that merely quotes it or a longer address containing it. Review L5: no-break and
    other Unicode spaces and letter case are ignored (`PersonalData::cleanAddress`); a new merge note carries the merged
    address as its marker (`merged_email`), older notes are recognised by the wordings of every shipped language.
13. **N107/N108 – the publish rule in Collections and Tags**: a role that does not publish (author level – the Writer
    preset or any custom author-level role) works with drafts only, as in Pages: a new collection item or category is
    hidden, an item or category on the site (or scheduled) is read-only, the list hides or trashes hidden items only, no
    permanent delete, the CSV/JSON import saves hidden items – in the admin and in the MCP collection tools over any
    connection (`Collections::isDraft`). Renaming, merging and deleting tags is for editors and administrators
    (`Tags::LIVE_ACTIONS`); a writer still creates tags from the news form. Editors, administrators and the Client and HR
    presets (editor level – HR keeps publishing the job openings) are unchanged; "Enquiries only" has no Collections.

**Upgrade notes.** Existing passkeys stay the second step after the password until registered again; nobody becomes
passkey-only by the update, and every account keeps signing in as before. A passkey added from now on needs no
authenticator app and counts as the second factor for `require_2fa`. Approving a new Claude connection with publishing may ask for the
password (or the passkey) once more; connections that exist keep working. An administrator changing someone else's e-mail
is asked for their own password. Drafts-only and read-only Claude connections no longer download files by address – send
the content, or connect with full access. Author-level roles no longer publish collection items or categories, or rename,
merge and delete tags – an editor does. After the security review: a passkey-only account confirms sensitive changes
with its passkey, never its password; a lock after wrong passwords no longer blocks a valid passkey; moving the site to
another host name asks for a confirmation and leaves the old passkeys out of the rules; new backup codes are longer
(xxxx-xxxx-xxxx-xxxx) – the old ones keep working; turning "passkeys only" off, changing the two-factor rule and making
someone an administrator ask for the administrator's password.

## 3.34 – job applications apart from enquiries (11 November 2026)

Applications to job openings leave the enquiries and get a section of their own. Migration 0119 creates
`ka_applications` (no foreign keys; `source_enquiry_id` unique, so a move never runs twice); data migration 0120 (the
highest number of the release) switches the feature `applications` on for a site with a Job openings collection,
starts `applications_months` at `job_applications_months` when that was set and otherwise at the site's
`enquiries_months` (an update never shortens the retention; 0 = keep stays keep), and moves every enquiry from a jobs
collection (`zdroj = kolekce:<idk>`) into an application – fields without file paths, CVs listed for sealing, position,
status, replies, responsible person (only one who may open Applications), the old note as an internal note, comments,
tasks and notifications – then deletes the enquiry row and a customer record created only from moved applications
(derived from the data: `ka_applications.source_contact_id`); a deal made from one keeps going without the link. The
move is resumable: each row in its own transaction, a run of at most 15 seconds, the rest on the next requests
(`data_migrations_unfinished`, `Core\Migration`). `KALETA_DB_VERSION` 120. New settings `applications_months` (6),
`applications_pool_months` (12), `applications_notify_full` (off), `applications_claude` (on), `application_templates`,
and the internal `applications_retention_confirmed` (the highest application id confirmed), `applications_seal_after`,
`applications_move_until`, `applications_move_deferred`, `applications_files_since` and `data_migrations_unfinished`;
`ka_applications` carries `attachment_paths` (where the files are, random names only) and `moved_at`. New MCP tools
`list_applications`, `get_application`, `update_application` and `reply_to_application` (extension `applications`, the
work set, never the essentials; English on both sides of the Translator). Additive keys: `site_info` – `features`
(`applications`: `enabled`, `claude`, `can_open`); `list_enquiries` – `applications_hint` on rows of kind job while the
feature is on; `my_work` – `applications_assigned`, `applications_unassigned`; the target `application` for `add_comment`,
`list_comments`, `save_task`, `list_tasks` and `assign`; the Form fields `purpose` and `pool_consent` in the builder
vocabulary; `get_application` – `attachments_locked`; `builder_schema` – `read_only` on a field; `erase_personal_data` –
`erased.applications_held`. No setting key, POST
field, MCP tool, parameter or Czech alias renamed.

1. **What an application is** (`Core\Applications`): a submission of a Form on a job's item page (the item template of a
   jobs collection, the rule of 2.11) or of a Form whose new property Purpose is "Job application" – only while the
   feature is on. It is stored in `ka_applications`, never in the enquiries: no customer record, no deal, no triage, no
   webhook and no "enquiry received" event. The position is looked up on the server – the job of the page the form came
   back to, or on a general form a field labelled like a position matched to an open job; nothing posted is trusted. A
   form imported by 3.33 stays an enquiry form (no Purpose, a page source) until it sits on a job page or gets the Purpose.
   Only someone who may open Applications changes the Purpose (`Build::$purposeAllowed`); others see it read-only and a
   save keeps what the form had.
2. **The section and who gets it**: Applications in the Workspace group is granted explicitly (`Module::GRANTED_EXPLICITLY`)
   – nobody but administrators has it after the update, and the screen tells an administrator to choose. The ready-made
   role HR (Roles) gives Applications, Collections (the job openings) and Requests, and nothing of enquiries or customers.
3. **CVs**: a narrow list of types (PDF, Word, ODT, RTF, text, JPEG, PNG; at most three files – more are refused with a
   message); the detected content must fit the extension and is never HTML, PHP, a script or a program. Each file is
   encrypted with its own random key in `storage/applications/` (not served by the web server on Apache – `storage/` and
   the folder carry a deny-all `.htaccess`; nginx needs the documented deny rule of `system/nginx.example.conf`); the keys,
   names and sizes are sealed with the Vault key of the purpose `applications` (`Vault::SEALED` – moved and resealed with
   the other secrets). A CV that cannot be stored fails the submission with a message to the applicant. A list the key
   cannot open is shown as "CVs cannot be opened – encryption key" (detail, list, System status, MCP), is never purged
   while locked, and while the Vault is `missing` a new list is sealed with the database key (`db:`) and resealed once the
   key is back. A file is downloaded only by a person with the section; MCP lists a CV by name and size and never passes
   its content to Claude. Every sealed file also carries its own key wrapped with the Vault key (header `KCV1`), is
   written next to its place and renamed, and the plain column `attachment_paths` names where the files are, so the
   files can always be found. Sealing a moved CV is crash-safe (`sealEntry`): the copy is written to a name derived from
   the old path, the row's list names it, the copy is opened with the stored key and compared, and only then the plain
   file goes – an interrupted run is finished by the next one (a leftover plain file is checked and removed, a copy that
   does not open is listed plain again). A new upload goes only once its row is stored; half-written files
   are removed after 7 days; an old encrypted file no row lists is set aside (`.orphan`) and removed only after it stayed
   unlisted 7 more days – listed again (a newer backup restored) or opened, it comes back (`sweepOrphans`, once a day). Sealing and the moves either way take one database
   lock (`Applications::lockFiles`); a move back deletes the application only while its list is the one it read.
4. **Statuses, responsibility, notes and tasks**: six fixed statuses – New, Reviewed, Interview, Offer, Hired, Rejected
   (with a reason) – any may follow any, every change in the history; a list with tabs (Open, Waiting = new without a
   reply for over a week, each status, All), filters and "with selected". A responsible person, internal notes, tasks and
   notifications use the target `application:<id>` (`Handover::KINDS`, `Assignment::KINDS`); a leaver's undecided
   applications go only to someone who may open Applications. Colleagues' notifications name an application only by its
   number and position.
5. **Replies with templates**: the enquiry reply machinery (SMTP only, Reply-To the sender, the signature, the history with
   its delivery state) with three templates – received, invitation, rejection – in every visitor language, rewritable per
   site language (`application_templates`). A form without a confirmation of its own now sends the applicant the
   "received" template – with no text the visitor typed: the name only when it is a plain name (letters, spaces, hyphens,
   apostrophes, at most 60 characters), the position is the job's own title. The mail log keeps "Reply to application #N: <site>", never a name or the position; the e-mail
   to the form's recipients carries the position and a link only unless `applications_notify_full` is on.
6. **Retention and future openings**: a decided application goes `applications_months` after the decision, an undecided
   one after that long without any activity (the responsible person is told 7 days before, only when they may open
   Applications); an optional consent checkbox
   on the form (`pool_consent`) keeps an application for `applications_pool_months`; a withdrawn consent is recorded by a
   person. Deletion removes the sealed files first, then the row, its notes, tasks and notifications.
7. **Personal data**: a personal data request finds the applications sent from an address (their own e-mail field – not one
   that merely names it) and erases them with their files – also when the CV list cannot be opened (the files are found
   from `attachment_paths`); one whose list cannot be opened and that has no `attachment_paths` stays and is reported
   (`applications_held`, the event `applications.delete_held`); the same for an administrator's delete; applications are never journalled for undo, never in the site export, blueprints or the fleet heartbeat,
   never sent to the site's AI assistant, and Claude reads them only through the connection of a user with the section
   while `applications_claude` is on – on every task path too (`list_tasks`, `complete_task`, `save_task`). The privacy
   text says so.
8. **The update on a site with career forms**: migration 0120 moves the enquiries of the jobs collections (see above);
   their old CV files stay in `storage/prilohy` until the daily clean-up seals them (an id cursor, 200 a day; the
   settings tab counts the CVs still waiting). Nothing moved – by 0120 or by the move by form – is purged until an
   administrator has saved Applications → Settings after it moved: `applications_retention_confirmed` is the highest
   application id confirmed then, so a later move (by anyone) gates only the rows it moved; until then the settings tab
   and the list say how many applications would go and since when, and System status notes moved applications that have
   waited more than 30 days (`moved_at`). A large site moves over several requests (2 s inside a visitor's page, 15 s from cron and the administration): the enquiries still to move stay out
   of everything people without Applications see – the list and detail, the CSV export, downloads and actions by id, My
   work, the customer's timeline, the dashboard, deals and testimonials from an enquiry, bell entries and MCP – and out of
   both retentions and the assistant's triage (`Enquiries::visible`, one condition; a unit test lists every query on the
   enquiries); a row that fails stays an enquiry and is named by number only in the event `applications.move_failed`. The
   customer clean-up runs in batches within the same time and the migration finishes only when no record is left to look
   at; the check is the delete itself, inside the transaction that unlinks the record (a record whose only other enquiry
   has already expired counts as lone and goes). Run by the update request of an older release, 0120 only switches the
   feature, the retention and what is to move on – nothing moves and no customer record goes until the 3.34 code serves
   a request (and not while the update checks itself – a probe older than 10 minutes is stale), so a rolled-back update strands nothing; that first run also takes
   the job enquiries that arrived in between. The move is recorded as counts (the change log and the event
   `applications.moved`), never a person.
9. **Move by form and one by one**: for a career form that is not on a job page, administrators move the enquiries of one
   form (name + source) to Applications and back in Applications → Move by form (`Core\ApplicationMove`, batches of 200,
   safe to run again; the way back decrypts the CVs into `storage/prilohy` and reads them back before anything goes – an
   application whose CVs cannot be opened or written stays an application and is reported). The way back is confirmed on
   a review of the chosen form that says how many move and how many stay and why: an application the retention of
   enquiries (or of job enquiries) would delete at once stays, and so do hired ones and those kept for future openings
   unless the administrator ticks that they go too; the consent, the status and its history do not exist in Enquiries.
   A person with both sections moves a single enquiry with "Move to Applications" on its detail – the same steps for one
   row.
10. **Across the admin**: My work lists the undecided applications one is responsible for and the new ones nobody is;
    Ctrl K finds an application by number, name or position (only with the section); the items list of a jobs
    collection shows Applications (new / all) per job; the builder fills a choice field with the open jobs.
11. **JobPosting**: an identifier, `directApply` when the job page holds a form, remote work from the new preset field
    Workplace (TELECOMMUTE with the company's country), the full address in the company's own town.
12. **Monthly report**: recruitment counts per status and position – never a person; in the month applications left the
    enquiries the enquiry tile says "counting changed" instead of showing a drop.
13. **Czech: a lost deal is "prohraná" again** (owner decision): the 3.32 glossary word "ztracená / ztráty / ztracené"
    for a lost deal or stage goes back to "prohraná / prohry / prohrané" in the Czech admin, reports and e-mails
    (`Core\Glossary`, its unit test pins "Prohraný" and forbids "ztracen…"); the rest of the 3.32 glossary stays, and
    English, German and Spanish are unchanged.
14. **Backups and keys**: backups hold the database only. The restore screen marks a backup older than the first encrypted
    CV or move (`applications_files_since`) and its confirmation says what is lost: applications received after it, and
    that moved ones come back as enquiries. A job enquiry restored next to its application twin stays moved for everyone,
    goes with its application and in the daily clean-up, and deleting it never removes a CV an application lists; a CV sealed after the backup opens from its encrypted copy
    with the key of its header (the download of a restored enquiry, the sealing taking it back for a restored
    application) while the Vault key is the same (or the previous signing key). A new signing key first seals again the CV
    lists held under the key in the database (`db:`) and is refused while one is left.

## 3.33 – import you can trust (11 November 2026)

A move to Kaleta that says what it did: the import lands where the old pages were, keeps what the old pages had and tells
what still needs a person. No migration (`KALETA_DB_VERSION` stays 118). New setting `starter_pages` (the installer's
record of its sample pages). New MCP tool `read_old_page` (read-only, non-essential, open world; listed only for
connections that may run `import_website`). New parameters `keep_starter_pages` and `replace_starter_pages` on
`import_website` and `import_wordpress`. No setting key, POST field, MCP tool, parameter or Czech
alias renamed; output keys are additive: `import_website` – `starter_pages` (preview), `starter_pages_result`,
`addresses_changed`, `old_site_reachable`, `kept`, `attention`, a starter choice's `how`, `visible` and `home`,
`home_waiting` in the result; `import_wordpress` – `starter_pages` (preview and summary, `home_waiting`),
`addresses_changed`; `read_old_page` – `partial` and `stylesheets_note`; `migration_report` – `on_sample_pages`, `site_wide_forms`, `title_changes`, `old_site_reachable` and
the row status `sample`; `site_audit` – `move`; `list_pages` – `layout_not_rebuilt`.

1. **Empty install for a move**: the installer offers "Empty site for a move" (`web=move`) – only a Home placeholder, the
   hidden privacy policy template and the default look; no About us, Services, Contact, news category or welcome news.
   Every install records its sample pages with a fingerprint of what it wrote (`Core\StarterPages`, setting
   `starter_pages`); "Start from an export" and every Kaleta export import write an empty record (`{}` – no sample pages,
   never the legacy rule). A site from 3.20–3.32 without a record has the legacy rule, which must prove the installer's
   own row: the k-th lowest page carries the k-th starter title and address, one shared `zmeneno` within 60 s after the
   first account was created, no description, SEO title, image or noindex, no build or text version, no translation, no
   row in `ka_import_mapa` and no imported Kaleta export – when in doubt it is not a sample page.
2. **Starter pages replaced**: when an import would create a page at the address of an untouched sample page (no edit
   stamp, no draft, the same fingerprint) – or the old home page meets the sample Home – the sample page goes to the trash
   under a free `-sample` address and the imported page takes the address (its subpages follow it). An edited or
   translated sample page is never replaced. A page recognised only by the legacy rule is never replaced by default: it
   is unticked in the admin preview and replaced over MCP only when `replace_starter_pages` names its old address. The
   sample Home is replaced and `home_page` switched only when the imported home page is visible – imports bring hidden
   pages, so the sample Home stays the home page (`/` never goes 404) and the preview, the result (`home_waiting`) and
   MCP `next` say what to do after publishing. The preview offers the choice per page (a ticked box in the admin,
   `keep_starter_pages` over MCP, `["*"]` = all) and says when a published sample page will be replaced by a hidden one;
   the result lists what was replaced and kept. A WordPress import analysed before 3.33 replaces none. Import and export
   lists the untouched sample pages of an existing site with how each was recognised and moves them to the trash in one
   step (Home stays, and so does a published page recognised only by the legacy rule).
3. **Nested addresses** (`Core\ImportPath`): both importers keep the old path, parents and all (`/services/heating/boilers`),
   instead of flattening it with a 301; the parent page is linked (also when it is imported after the child). Over 120
   characters the last part is shortened (never below 20); a first part the system uses lands at the last part as before.
   Redirects only where the address changed; every changed address is listed.
4. **What the URL importer keeps** (`Builder\HtmlWidgets`): page-builder widgets are recognised generically, by structure
   and meaning – the ARIA pattern (a button with `aria-controls` and its panel, `role=tab`/`tabpanel`), `<details>`, the
   addresses of map and video frames, players drawn by a script, counters in data attributes – with no code path per
   builder. They become Form, FAQ, Tabs, Video, Map, Embed and Counter elements; a form whose fields a script draws becomes
   a visible placeholder and an attention line; honeypot and captcha fields are left out. Linked files (PDFs, documents,
   videos) go into Media within the download limits (10 per page, 200 files and 300 MB per import run); a video file that
   did not come into Media is left out with an attention line, never hotlinked. The old `<title>` becomes the SEO title
   and `og:image` the share image. Tested with fixture pages of Elementor,
   Divi, WPBakery, Gutenberg, Breakdance, Squarespace, Webflow and Wix.
5. **build_from_html** shares the recognisers: map and video frames, embedded booking pages and forms, `data-counter`
   numbers, accordions and tabs become their elements (also for an administrator, whose other frames stay Custom HTML;
   an autoplay, loop or muted `<video>` – a hero or background video – stays Custom HTML for an administrator); the notes
   say what was recognised.
6. **read_old_page** (`Core\OldPage`): an old page cut into header, top-level content blocks and footer as cleaned HTML,
   each with its background, colours and fonts, plus the page's palette, fonts, CSS custom properties and base look – so
   Claude rebuilds a layout without a second connection. It reads the old site like `import_website` (public addresses,
   pinned connection, limits, robots.txt, politeness gap), only for administrators whose connection may import; the answer
   marks the page as untrusted data. CSS is read in linear time (a rule body over 20 KB is skipped) and the stylesheets
   share a 20 s budget with the gaps between requests – past it the answer is `partial`.
7. **Layout queue** (`Core\ImportLayout`): both importers remember a fingerprint of the build they stored (in
   `ka_import_mapa`, no migration); a page whose published build still has it and that has no draft is "layout not rebuilt
   yet" – a label and the tab "Layout not rebuilt (n)" in the admin list of pages, `layout_not_rebuilt` in `list_pages`.
   Any edit of the build clears it; discarding the draft of an untouched page brings it back. The cleanup job forgets the
   fingerprint of a rebuilt page, so it is never hashed again.
8. **Honest migration report**: an old address that lands on an untouched sample page is an error (`sample_page`), not
   "ok"; a form on most old pages (a newsletter pop-up, a footer form) is reported once as a site-wide form with one site
   check, `form_missing` stays on pages with a form of their own; a changed title is a note; an old site that never
   answered is said plainly (also in `import_website`). Attention lines of an import are stored in English and shown in
   the reader's language – the same over MCP and in the admin.
9. **Move block** (`Core\MoveStatus`): Site audit (above the hand-over checklist) and `site_audit` (`move`) show where a
   move stands – pages and news imported, imported pages whose layout is not rebuilt yet (the same flag as the list of
   pages), sample pages left, redirects, lost and site-wide forms, whether the newest report is clean – counts and links
   only, nothing new stored. A site without imported pages or a report never sees it.

## 3.32 – the CRM for daily use, and a safety net (10 November 2026)

The first release of the plan of 10 November – 10 December: the Workspace read and used every day, and a safety net under
the whole system. Migration 0118 adds two indexes (`ix_poptavky_datum`, `ix_notifications_target`); `KALETA_DB_VERSION`
118. New setting `default_currency`. No setting key, POST field, MCP tool, parameter or Czech alias renamed; MCP changes
are additive: `save_deal` with `enquiry` titles the deal by who and what unless `title` is given and makes the creator
responsible when nobody is named, and `my_work` lists unanswered enquiries nobody handles whether read or not, while they
are new or no older than 30 days. MCP keeps
raw numbers for deal values and keeps the form and number for enquiries (no `name`).

1. **Names** (`Core\RecordTitle`): an enquiry is named by who and what – the person's name (else the company, else the
   e-mail) and the collection topic or the first six words of the message – in the enquiry list (new Who column), the
   enquiry's page title, My work, task rows, the bell and the dashboard's latest enquiries; a deal names its source
   enquiry. A place in the bell shows the name only to someone who may open that section; e-mails, MCP `my_work` and the
   change log keep the number and the form (a deal is still named only by its number there). The form notification's
   subject adds who wrote it – the name or the company, never the e-mail address; the mail log (`ka_posta.predmet`) and
   the `mail.failed` event keep only "<form>: <site>" (`Mail::send` `$logSubject`; a queued message keeps the full subject
   in its body until it is sent). A deal made from an enquiry does not outlive its person: wherever the enquiry is deleted,
   expires, is erased or anonymised, a deal title that is still the generated one, names who wrote or quotes the message
   becomes "#<id> – <topic>" before the enquiry data goes (`Deals::forgetEnquiryWords`, `Deals::neutralTitle`; erasing or
   anonymising the customer does the same).
2. **My work**: an enquiry stays under "Unanswered enquiries nobody is responsible for" until someone is responsible or a
   reply is sent – opening it is not handling it – while it is new or arrived within the last 30 days
   (`MyWork::UNASSIGNED_DAYS`; the dashboard tile does not query a list it leaves out). "Take it" makes such an enquiry yours (only while nobody has it). Every
   task can be edited in its row, and its title opens the record it is about.
3. **Create deal and defaults**: "Create deal" on an enquiry opens a short New deal form prefilled from it (title from who
   and what, customer, company, the person handling the enquiry, first open stage; value, currency and close offered but
   empty; a customer not linked yet shows as "the enquiry's customer" and is linked when the deal is made, "—" is
   explicitly nobody). A new deal without a word about its responsible person gets its creator; an explicit nobody stays nobody. The
   reply form of an enquiry offers "Follow up if they do not answer" (tomorrow, in 3 days, in a week) as a task of one's own.
4. **Glossary** (`Core\Glossary`, pinned by a unit test in cs, de and es): "Responsible person" everywhere (was "Handled
   by" on an enquiry and "For" on a task; the bell says "… made you responsible"); the people of the CRM are Customers
   ("New customer", tabs "People" and "Companies"); in Czech the enquiry kind Sales is "Prodej" (a deal stays "Obchod") and
   a lost stage is "ztracená" in every sentence.
5. **Money and default currency**: one formatter (`Deals::formatValue`, `Deals::moneyFormat`) for cards, lists, totals,
   the deal page and the customer's deals – thousands separated, `.00` left out, the sign or code placed by the admin
   language (£18,000, 18 000 Kč). Settings → General → Currency (`default_currency`, `Deals::defaultCurrency`): automatic
   = the company's country, else the currency most of the site's deals use (an existing site keeps its currency), else
   CZK on a Czech site and EUR elsewhere as in 3.31 – the time zone is no evidence; a value saved without a currency takes
   it.
6. **Row buttons, landing, dashboard, look bar**: row actions are at least 32 px high (40 px on touch screens), 8 px apart.
   People who see no content section land on My work after sign-in (`Admin\Kernel::landsOnMyWork`; administrators keep
   the Dashboard). The dashboard leads with Waiting for you and the tiles; Connect Claude, First steps and the Ask Claude
   examples fold away. The unpublished-changes bar shows only on the dashboard and the Appearance screens.
7. **Accessibility and System status**: Privacy and cookies fits a phone; a table wrapper that scrolls sideways is a
   focusable, named region; yes/no boxes are named by their row; the Statistics and dashboard charts are described for
   screen readers. System status lists its problems first (linked to their rows) and folds groups that are all fine, and
   warns when the daily clean-up (the retention of personal data) has not succeeded for more than 2 days
   (`Scheduler::cleanupStale`). The dashboard's latest enquiries leave spam out, as the enquiry list does.
8. **Safety net**: a PHP deprecation is logged once a day and the page goes on (`App::handleError`; the test suites set
   `KALETA_STRICT_DEPRECATIONS` and still fail on one); `Core\ErrorLog` is the one writer of `chyby.log` – request
   method and path, user number, version and a short trace, e-mails and tokens masked (also 32+ letters-only or
   digits-only strings and the value of "Duplicate entry '…'"), rotated at 1 MB under a lock that re-checks the file, so
   two requests never rotate the history away; System status ignores the cut first line of the log's tail. No clean-up runs
   on a GET page load any more: the trash of news, pages and items and the sweep of orphaned threads moved to the new
   daily job `trash`, the enquiry retention stays in `cleanup`. CI guards: `tools/check-migrations.php` (numbering,
   `KALETA_DB_VERSION`, shipped migrations untouched), `node --check` on every script, a PHPStan checksum and pinned
   browser test packages. `tools/test.sh` stops every background server it started on exit.

## 3.31 – the sales pipeline, CRM stage 6 (8 November 2026)

Stage 6 of the staged CRM (owner, 1 November): one pipeline of deals next to contacts, enquiries and tasks. Migration 0117
adds `ka_deals` and `ka_deal_stage_history`; `KALETA_DB_VERSION` 117. No setting key, POST field, MCP tool, parameter or
Czech alias renamed; new non-essential MCP tools `list_deals`, `save_deal`, `move_deal` and `pipeline_summary`.

1. **Deals** (`Core\Deals`, admin `Modules\Pipeline` in the Workspace group): a board and a list, a deal page with its
   history, comments and tasks, boxes on the contact, company and enquiry pages, and a "Create deal" step from an enquiry.
   A value is a number and a currency only; no forecasts, no weighted totals.
2. **Stages** (setting `pipeline_stages`, 3–12 stages, each open, won or lost): every move is kept in the history; won and
   lost close the deal and lost asks for a reason (`Deals::LOST_REASONS`).
3. **Work on a deal**: `deal:<id>` is a target for comments, tasks, notifications and responsibility
   (`Assignment::KINDS['deal']`); the bell and e-mails name a deal only by its number. My work and the Team tab list deal
   tasks. A unit test now checks that every target kind is parsed, swept, assignable and labelled.
4. **Privacy**: an enquiry linked to a deal is kept while the deal is open and for the retention period after it closes;
   a contact with an open deal is not anonymised. Erasing or anonymising a contact leaves the deal without the person
   (`Deals::unlinkContacts`), and comments on that person's deals follow the rule of the person's own comments (erased –
   deleted, anonymised – text removed). The personal data file lists the comments and tasks under each deal.
5. **Reports**: the monthly report and summaries show counts only, never values. Merging two contacts moves their deals;
   the site export leaves deals out; deals are not journalled for undo.
6. **Fixes**: the Settings redirect for a moved field goes only to a same-origin http(s) path (code scanning #44); the
   dummy bcrypt hashes in `Core\Auth` are no longer written as one literal (code scanning #45); a Fleet expiry reminder
   whose e-mail fails is retried by the mail queue (after 5, 30, 120 and 720 minutes), and `fleet_expiry` reports how many
   are waiting.

**3.31.1 (10 November 2026):** fixes after 3.31 (owner, 9 November). No migration; no setting, MCP tool, parameter or
Czech alias renamed; new setting `fleet_certificate_reminders`, new MCP output key `fleet_calendar.certificate_reminder_days_before`.
1. **Stages keep their kind while deals are in them**: `Deals::saveStages` refuses to change open/won/lost of a stage that
   holds deals that do not fit the new kind and says how many (`Deals::dealsFitKind` – data left inconsistent by 3.31.0
   can still be repaired); labels and order still change.
2. **A customer's timeline without Pipeline access** shows a deal only as "A deal" with its time and number – no title,
   stage, person or link (`Deals::neutralTimeline`, also in MCP `get_contact`).
3. **`save_deal` with an enquiry honours `stage`** (an open stage; the first open stage stays the default).
4. **Fleet certificate reminders 14 and 7 days before** (`fleet_certificate_reminders`); domain registrations keep
   `fleet_expiry_reminders` (30 and 7). A reminder already sent within a threshold counts for it (`Calendar::covered`).
5. **Today: an update rollout held back by the pilot sites for more than 3 days** is one item per release (also in MCP
   `fleet_today`), linking to the Rollout tab, which now says how to release it.
6. **Backups**: an encrypted copy uploaded back for a restore (`.enc`) no longer counts as a local backup anywhere
   (`Backup::listLocal` – schedule, System status, dashboard, monthly report, `get_health`, heartbeat); local backups and
   uploaded copies rotate separately (10 each, ties in the same second broken by name) and a restore holds its file with its
   own marker (`.hold-<name>.<token>`, expired after an hour and then deleted) and rotates only after it finished; a failed off-site copy records `backup.failed` (`offsite`; for media once when it starts failing) with a
   short text from `RemoteBackup::failureText` (no password, user name, e-mail addresses or paths; texts saved before
   3.31.1 are masked when System status, `get_health` or the heartbeat read them).
7. **Smaller**: System status points the automatic suspension and its warnings to Settings → Security; Customers and Pipeline link to their
   own guide articles; Czech labels for the customer CSV import and export.

**3.31.2 (10 November 2026):** security release from the deep audit of 10 November (N99–N103). No migration; no MCP tool,
parameter or Czech alias changed.
1. **N99 (high): script through a builder class.** `image/web.js` swaps a collection list only from the same origin and
   path and only from an HTML answer of that page; class names starting with `ka-` are reserved for Kaleta
   (`Build::CLASS_PATTERN` – builder, MCP, shared classes, imports, kits) and are stripped from builds saved earlier.
2. **N100:** turning two-step sign-in on asks for the current password; an account that has a second factor keeps it
   until it is turned off with the password. Recovery (backup code, administrator reset) is unchanged.
3. **N101:** a personal token needs the current password; a password change (My account, or by an administrator in Users)
   revokes the account's personal tokens unless the form says otherwise. The update itself revokes nothing.
4. **N102:** `/ulohy` (cron and the check after an update) runs in maintenance mode, so an update is no longer rolled back
   there and tasks keep running.
5. **N103:** a failed automatic update is tried again after 1 hour and after 12 hours (`Updater::RETRY_DELAYS`); the check
   re-asks on 502/503/504; the site e-mail hears of the first and the last failure.
6. **Pre-release review:** in Users an administrator's own e-mail, password and two-factor reset are ignored (the form
   points to My account, which asks for the current password); setting another user's password or turning off their
   second factor asks for the acting administrator's current password (recovery unchanged: an administrator resets
   others; a locked-out sole administrator has the reset e-mail and backup codes).
7. **Pre-release review:** every "current password" check (`Auth::confirmPassword` – My account, Users) counts on the
   sign-in's counter: ten wrong in a row lock the account for 15 minutes; the session stays and the form says so.
8. **Pre-release review:** when another installation holds the update lock, the background job makes no backup and
   postpones its try by 10 minutes (`Updater::BUSY_WAIT`, `update_attempt` = `verze|pokusy|další`) instead of retrying
   on every request.
9. **Pre-release review:** rich text sanitized by `Html::safe` (news and page texts of non-administrators, category and
   tag descriptions, imports, a collection field in Custom HTML) drops `ka-` classes (any case); the editor writes none.

## 3.30 – the Fleet console, second release: inventory, expiry calendar, rollout and console tasks (3 November 2026)

The second of two Fleet console releases for an owner running about twenty sites (owner, 3 November). The console still
never reaches into sites: sites report and ask, the console answers and links. Migration 0116 adds
`ka_fleet_sites.update_window`, `ka_fleet_customers.update_window` and `ka_fleet_expiry_reminders` and turns `canary` rings
into `pilot`; `KALETA_DB_VERSION` 116. No setting key, POST field, MCP tool, parameter or Czech alias renamed (`list_sites`
reports the ring `pilot` where it said `canary`); new non-essential MCP tools `fleet_inventory`, `fleet_calendar` and
`fleet_plan`, and the prompt `fleet_fix`.

1. **Inventory** (`Fleet\Inventory`): version, channel, PHP, database, web server family, features, add-ons, languages and
   last report per site, a filter per column, search and CSV export (formulas blocked). New heartbeat keys `db_server`,
   `web_server`, `features`, `addons`, `languages`, `recovery_key_since` – system names and a day only, bounded by
   `Inventory::clean`.
2. **Expiry calendar** (`Fleet\Calendar`): certificate and domain dates on a month view and a list with the thresholds of
   `Fleet\Checks`, recovery keys, reminders by the hourly job `fleet_expiry` (30 and 7 days by default) once per date and
   threshold (`ka_fleet_expiry_reminders`), e-mail to the alert recipients and the bell for administrators; an iCal feed per
   administrator (`/fleet/calendar.ics`, only its hash stored, revocable).
3. **Rollout** (`Fleet\Rollout`): rings pilot / normal / careful with delays (0 h, 48 h, 168 h by default); normal and careful
   sites also wait until every pilot runs the release without problems (a pilot on a newer version counts; one that
   stopped reporting while healthy is left out); maintenance windows per customer with a per-site
   override (at least two hours; a window crossing midnight belongs to the day it starts). Security releases and versions allowed by hand still
   go everywhere at once. A Rollout tab shows per ring what is updated, may update, waits, is held by pilots or failed.
4. **Console tasks** (`Fleet\ConsoleTasks`): 3.27 tasks about `fleet_site:<id>` or `fleet_customer:<id>` – a panel on the site
   page and a new customer page, counts in Sites and Customers, overdue tasks on Today (amber), My work, the bell and
   reminders as usual; a task follows its site, a customer with an open task stays, merging moves tasks.
5. **Fleet plan for Claude** (`Fleet\Plan`, MCP `fleet_plan`, prompt `fleet_fix`): per site the open Today items, console
   tasks and the site's own connector address (`<url>/mcp`, never a token); Claude works one site at a time through that
   site's connection; the console runs nothing. The site page shows the connector address with a copy button.

## 3.29 – one fleet screen for twenty sites, and visits without bots (3 November 2026)

The first of two Fleet console releases for an owner running about twenty sites (owner, 3 November: "Do just first and
second release"), plus honest visit numbers (owner, 3 November: visits "crazy high … compared to the Google Analytics").
The console still never reaches into sites: sites report, the console only links. Migration 0115 adds `views` and
`window_start` to `ka_stat_navstevnici`; `KALETA_DB_VERSION` 115. No setting key, POST field, MCP tool, parameter or Czech
alias renamed; new non-essential MCP tools `fleet_today` and `fleet_health`; `get_stats` gains `counting` and
`confirmed_since`.

1. **Today** (the console's new start tab): everything that needs attention across all sites in one ranked list – urgent
   first, then by weight and age – with the site, the customer, how long it has lasted and an Open link the console builds
   from the site's address and a fixed admin path (`Fleet\Checks::link`). Filters by customer and severity; the Inbox is
   its own tab, old inbox links keep working.
2. **Health matrix:** one row per site, one column per check (`Fleet\Checks::CHECKS`, 18 checks: uptime, reporting,
   updates, off-site and local backup, certificate, domain, mail records, SMTP, two-step sign-in, automatic updates, cookie
   scan, privacy policy, accessibility statement, handover, Claude connection, jobs, cron), worst first or by customer;
   sites before 3.29 show "Update the site to see".
3. **Workload:** enquiries this and last week, unanswered after 24 h, median hours to first reply, open and overdue tasks,
   new customers – per site and in total, counts only.
4. **Heartbeat:** sites now also send states, days and counts for off-site backup, mail setup, two-step sign-in, the
   cookie scan, the privacy and accessibility pages, the handover checklist and the workload – never hosts, names,
   addresses or texts; the console bounds every new key (`Fleet\Checks::clean`).
5. **Visits confirmed by the browser:** a page view counts only when `image/vitals.js` reports a page actually shown to a
   person (`POST /hit`, signed path, no cookies); `Front\Stats::hit` re-checks bots (a longer list), prefetch, origin,
   signed-in users and a flood cap (300 views a day, 10 in 10 seconds). Rendering and the page cache count nothing; signed-in
   users are never counted; visitors without JavaScript are no longer counted. Old rows stay; Statistics, the monthly report
   and the chart mark the day the new counting started (`stats_confirmed_since`).
6. **Admin footer:** the heart link reads "Support the development of Kaleta CMS" (Czech "Podpořte vývoj Kaleta CMS").

**3.29.1 (3 November 2026):** say why the visits dropped, a quieter menu, and password links that work again (owner,
3 November). No migration; no setting, MCP tool, parameter or Czech alias renamed.
1. **Visits drop explained:** `Front\Stats::spansSwitch`/`recentSwitch` is the one rule wherever visits are compared or
   charted – the dashboard chart, the monthly report (tile, rows, e-mail, page), MCP (`get_stats.counting_note`,
   `get_monthly_report.counting_changed`, `get_site.visits_counting_changed`) and the Fleet console (site page, fleet
   reports): across the switch to browser-confirmed counting a drop is marked "counting changed on …", never a down arrow
   or an alert. The heartbeat carries `stats_confirmed_since`, bounded by `Fleet\Console::day`.
2. **Menu after sign-in:** only Content is open (`Admin\MenuGroups::OPEN_AT_SIGN_IN`), plus the group of the current screen;
   the person's own opening and folding lasts until they sign out.
3. **Invitation and password links set the password again** (PR #35): `Admin\PasswordReset::page()` let its empty defaults
   win over the token since 1.4.0, so the form posted an empty token and no password was ever saved. Also: sign-in with an
   e-mail address when exactly one account has it (same limits, lock and two-step checks, no enumeration), and a password
   link opened in a signed-in browser signs that browser out after the new password is saved.

## 3.28 – customers: contacts and companies (5 November 2026)

Stage 5 of the team work and the core of the built-in CRM (owner, 3 November: "ok start the step 5"; stage 4 skipped). From
here on Kaleta holds a customer database. Migration 0114 adds `ka_contacts`, `ka_companies`, `ka_contact_activities` and a
`contact_id` on enquiries, bookings and newsletter subscribers; `KALETA_DB_VERSION` 114. No setting key, POST field, MCP tool,
parameter or Czech alias renamed; new non-essential MCP tools `list_contacts`, `get_contact`, `save_contact`, `log_activity`
and `merge_contacts` (also in the `work` tool set).

1. **Customers** (Workspace → Customers, section `contacts`, given by the migration to everyone who has Enquiries): a list with
   search and filters, a company list, a customer's detail with a timeline of enquiries, replies, bookings, the subscription,
   comments, tasks and logged calls, meetings, e-mails and notes; a company's detail; CSV export and import for
   administrators; Ctrl K finds customers.
2. **One record per person:** new enquiries, bookings and confirmed subscriptions are linked after the response by the
   normalised e-mail address; older rows are linked by a background job in batches. Two different addresses are never merged
   by themselves – administrators merge by hand. A company is suggested from the e-mail domain, never for free-mail.
3. **A customer box** on every enquiry and booking.
4. **Retention and privacy:** `contacts_months` (default = the enquiries' period) anonymises customers with no activity; an
   expired enquiry leaves "first contact on … through the form …" without the message; finding, exporting and erasing personal
   data cover customers; the record of processing has "Customer relations"; Claude's changes to customers cannot be undone.
5. **Encrypted off-site backups (D-W12):** the database copy for FTPS or S3 is encrypted (XChaCha20-Poly1305, or AES-256-GCM
   without sodium) with a recovery key kept outside the database; until an administrator saves the key, off-site database
   copies wait and the site says so; restoring on a new hosting needs the key.

## 3.27 – tasks and follow-ups (4 November 2026)

Stage 3 of the team work (owner, 2 November: "Start with Step 3"). Migration 0113 adds `ka_tasks`; `KALETA_DB_VERSION` 113.
No setting key, POST field, MCP tool, parameter or Czech alias renamed; new non-essential MCP tools `list_tasks`, `save_task`
and `complete_task` (also in the `work` tool set), `my_work` gains `tasks`. No subtasks, dependencies, time tracking or
recurrence.

1. **Tasks** (`Core\Tasks`) on enquiries, pages and collection items or on their own: title, person, due date, optional reminder;
   anyone for themselves, someone else only when both may open the record; the person, the creator or an administrator changes
   it.
2. **Follow-ups:** after a reply, one click adds "Follow up: <form>" for tomorrow, in 3 days or in a week; pages and items with a
   review date offer a task for that day.
3. **My work:** tasks first – overdue, today, the next 7 days, later – with Done and snooze; a Team tab for administrators.
4. **Reminders:** the scheduler job `tasks` notifies once when a reminder or due time passes (`task_due` in the bell and by
   e-mail as each person chose).
5. **Hand to Claude:** a task becomes an Ask Claude request with a link back.
6. **Leavers and privacy:** open tasks are part of the hand-over; tasks handed to nobody (or left on a removed or blocked
   account) are listed under "Not assigned" in the Team tab with "Reassign to…" (MCP `list_tasks` `assignee:none` for
   administrators); tasks follow an enquiry's deletion and anonymisation.

## 3.26 – comments, mentions and notifications (6 November 2026)

Stage 2 of the team work: the site is where its team talks. Migration 0112 adds `ka_notifications` and
`ka_uzivatele.notify_email`; `KALETA_DB_VERSION` 112. No setting key, POST field, MCP tool, parameter or Czech alias renamed;
new non-essential MCP tools `list_comments` and `add_comment`, and a third tool set `work` for employees' own Claude
connections (existing connections keep `all` or `essentials`).

1. **Comments:** threads on pages (page settings and a Team tab in the builder next to the client's draft comments) and on
   collection items, next to the enquiry notes of 3.25; authors edit and delete their own, administrators any; plain text;
   comments go with their page or item when it is deleted for good.
2. **@mentions** in every thread with suggestions of the colleagues who may open that place; the server refuses anyone else.
3. **Notifications:** a bell with the unread count in the header and a Notifications screen; mentions, comments on my pages
   and items, assignments and review reminders; e-mail right away, once a day (about 08:00) or never, chosen in My account;
   kept 90 days; never the text of an enquiry.
4. **For Claude:** `list_comments` and `add_comment` (mentions only on full-access connections); the `work` tool set with the
   tools an employee needs (My work, enquiries, comments, assign, signature, requests, notebook, pages, collection items).
5. **Builder:** spacing and colours are chosen from the design system (with "Custom…" checked in the field).

**3.26.1 (3 November 2026):** a monthly report you want to read (owner request of 2 November). No migration; no setting, MCP
tool or parameter renamed; `get_monthly_report` gains `uptime` and `care`.
- **One look everywhere** (`Core\ReportVisual`): the e-mail, the report page and its print share the same components – a
  band with the month, a one-sentence summary, up to four headline tiles with the change against the month before, bar and
  column charts; tables and inline styles only, readable in Gmail, Outlook and Apple Mail and in their dark modes.
- **What it took to run the site** (`Core\ReportSummary::care`): the month's work as counts – done automatically, by Claude
  and by people – and how often the site needed a person's decision. Never hours, a work log or money.
- **Uptime:** a site paired with a fleet console fetches its own uptime days once a day (`/fleet/uptime`, signed both ways;
  older consoles answer 404 and nothing breaks) and the report shows them in the same strip as the Fleet site detail
  (`Core\UptimeStrip`, also used by the Fleet detail and the customer reports). Without a console the e-mail has no uptime part.
- **Fix (N3261-1):** after an update, background jobs no longer run in the same request with the previous version's code
  (`Updater::installedNow()`), so the update check cannot overwrite the new version line.

## 3.25 – notes, a builder safety net and the Workspace menu (4 November 2026)

Owner decisions of 2 November 2026: no support or ticketing system; Content stays above Workspace in the menu. Migration 0111
adds `ka_comments` (enquiry notes now, comments on pages and items later); `KALETA_DB_VERSION` 111. No setting key, POST field,
MCP tool, parameter or Czech alias renamed; `update_enquiry` gains `add_note`, `list_enquiries` gains `notes_count`,
`list_build_versions` gains `kind` (draft history entries), `restore_build_version` accepts them.

1. **Enquiry thread:** internal notes are a history (author and time, never overwritten; the old note stays as the summary);
   the detail shows the customer's message, the replies and the notes in time order; a reply quotes the customer's message and
   gets the subject "Re: …". Notes follow the enquiry's retention, anonymisation and erasure.
2. **Builder safety net:** the Versions dialog lists the last 10 autosaves of the draft ("Draft – today 14:02 (by …)") next to
   the published versions; Compare shows a per-section text diff against the current draft; loading an autosave is undoable.
3. **Menu:** Dashboard, My work, Content, Workspace (Enquiries, Bookings), Appearance, Claude, Site care, Administration;
   Statistics moves to Site care, Business details to Content, Subscribers become a tab of Newsletter; groups fold and remember
   their state; anyone with 8 items or fewer gets a flat list; collection shortcuts show 5 and "More…".
4. **One link picker** for every link field in the builder and the menu editor: pages, e-mail and phone, by keyboard too.

## 3.24 – team-ready website (2 November 2026)

The first step towards a website a small company's team works in every day (owner decisions of 2 November 2026: a
responsible person means responsibility only – no approval step and no access limit; notifications by e-mail; all of it in
the core). Migration 0110 adds `ka_stranky.owner_id`, `ka_kolekce_polozky.owner_id` and an index on assigned enquiries;
`KALETA_DB_VERSION` 110. No setting key, POST field, MCP tool, parameter or Czech alias renamed; new non-essential MCP tools
`my_work` and `assign`, `update_enquiry` gains `assignee`, `list_pages` / `list_collection_items` / `list_enquiries` gain
`owner` / `assignee`, `list_pending_review` gains `drafted_by`.

1. **Faster site while the team works (T1):** the public page cache is cleared only by actions that can change what the site
   shows; enquiries, notes, requests, users' own work, mail and report settings and the neutral MCP tools keep it. Every admin
   section, action and MCP write tool is classified, and an unclassified one clears. The administration also runs the light
   background jobs after its answer, so reminders and mail retries run on sites without cron.
2. **Responsible person:** pages and collection items have one; a Mine tab in Pages and in collection items; an e-mail to the
   person a page, an item or an enquiry is given to (never to oneself, never the enquiry content); a dashboard tile "Assigned
   to me"; review-by reminders go to the responsible person, at most one e-mail a day.
3. **My work:** one screen with my open enquiries, unassigned new ones, my pages and items that need a look and my requests
   Claude answered; first in the menu for everyone but administrators.
4. **When someone leaves:** Users shows what a person is responsible for and hands it over in one step, also when blocking or
   deleting the account.
5. **Builder:** a new page starts in the builder (empty builder page, a ready-made layout or a simple text page); the page
   title is not offered twice; "Draft by …" in Pages, the builder and Waiting for you.

## 3.23 – handover (1 November 2026)

The fifth release from the CPO and Head of UX audits of 30 October: a site that can be handed over to a client. No migration;
`KALETA_DB_VERSION` stays 109. No setting key, POST field, MCP tool, parameter or Czech alias renamed; `site_audit` returns a
new `handover_checklist`, `builder_schema` field definitions carry a `source` hint.

1. **Settings split (C12, D4):** General keeps the site, home page, news, time zone, maintenance, screen mode, sharing and
   social networks and more options; new tabs Languages (site language, further versions, their names and descriptions, the
   same address in every language), Security (two-factor policy, automatic suspension, a link to Firewall) and Agency
   ("Built and looked after by"). Each tab saves only its own fields; a 3.22 General form left open still saves as before;
   old `tab=general#field` links land on the field's new tab.
2. **Reporting to a console (C8):** the former "Fleet console" tab, last, shown only when an agency is named or the site
   already reports to a console.
3. **Handing over to a client (C17):** one checklist with "x of y done" in Site audit instead of two groups; new checks for a
   client account (Client role or the Appearance area), the monthly report recipient, SMTP set up and tested (the last
   accepted message is recorded in `smtp_last_ok`), Claude settings saved once, the agency contact and the Notebook.
4. **UI vocabulary (C18):** English source strings for the News, Users and Settings modules and the menu paths (Czech
   unchanged); "Ask Claude" everywhere in the UI, "request" for one item; the first Site appearance tab is "Styles"; a UI
   vocabulary section in the glossary.
5. **Draft look for the Appearance area:** members with the Appearance area preview the draft look and the menu draft on the
   site with a read-only look bar; publishing the look stays with the administrator.
6. **Choices instead of typed keys and ids (U10):** Collection list, Store locator, Booking, News list and Previous/next take
   the collection, field, category, service and person from selects filled with the site's data (new read-only builder
   action `build_choices`, same permissions as the builder); "Custom…" for anything else; a stored value that no longer exists
   is shown as "(not found)", never dropped.
7. **Builder on a tablet (U15):** below 1024 px the panels become icon rails that open over the canvas (Esc closes), the Add
   panel has two columns and the top bar wraps; the canvas keeps about 88 % of an 820 px screen.

**3.23.1 (2 November 2026):** fixes from the CPO and Head of UX re-audits of 3.23.0 (`kaleta-audity/cpo-admin-2026-11-01.md`,
`ux-builder-2026-11-01.md`). No migration; no setting, MCP tool or parameter added or renamed.
- **Client role (N-C1, N-C9):** the ready-made Client preset now includes the Appearance area and Business details (D1); the
  handover row names what a client account lacks and links New user with the Client role already chosen; own two-step sign-in
  and the privacy-policy first step link to the exact place.
- **Mail language (N-C2):** draft-comment and testimonial-request e-mails fall back to the site language, never Czech; users
  created by an administrator keep an admin language.
- **Change log (N-C3):** one row per action with the record id ("reply #3"); a refused action writes no row.
- **Builder (N-U1, N-U5, N-U13, N-U15, N-U16):** a Word paste while editing on the canvas is cleaned like in the panel (lists
  stay lists); the tablet rails now apply up to 1179 px; the first selection at rail widths opens Properties; Alt+arrow moves
  are announced to screen readers; no console error after "Edit here".
- **Phone and wording (N-C4–N-C7, N-C10–N-C12, N-C15, C4, C18):** System status wraps on a phone and Settings tabs become a
  select below 600 px; the last stale menu paths are links; the reply form says when no signature goes with it; the
  testimonial request shows only on resolved customer enquiries, folded under the main actions, in one plain sentence.
- **Tests:** a local SMTP sink in the browser suite (enquiry reply, Appearance-area member, every Settings tab saved twice).

## 3.22 – content manager and replies (1 November 2026)

The fourth release from the CPO and Head of UX audits of 30 October: a role for the client's marketing person, replies sent
from the admin, and text that comes in from Word. Migrations 0108 (`ka_poptavky.replies`) and 0109 (`canonical_url` on pages,
news and collection items); `KALETA_DB_VERSION` 109. MCP: new tool `reply_to_enquiry` (sends a real e-mail, needs
`confirm: true` and a full-access connection), new parameter `canonical_url` on the page, news and collection item tools, new
Form property `confirmation_text`, new `site_info` key `can_edit_appearance`. Existing tools, parameters and Czech aliases
unchanged.

1. **Appearance area for roles (C9, D1):** an optional area "Appearance: menu, site parts, pop-ups and components" for roles
   and the per-user access. Off for every existing role and user; Site appearance (colours and fonts), settings, users,
   backups and Claude settings stay with the administrator. Every endpoint of those modules, the builder actions they share,
   their previews and the MCP tools check the area on the server. Changes that go live at once (publishing the menu, pop-up
   switches, saving a component or a part variant) also need permission to publish; a draft-only role saves drafts.
2. **Send a reply from the enquiry (C10, D2):** the drafted reply in an editable field, sent through the site's SMTP with the
   site's sender, Reply-To of the person replying and their e-mail signature, to the enquiry's own address only. The enquiry
   records who replied, when, the text and the delivery state; it is resolved unless "Keep the enquiry open" is ticked.
   Without SMTP the mail-program link stays. Anonymising keeps who and when only. A message's own Reply-To now wins over the
   site's reply address in all mail, so enquiry notifications keep the visitor's address.
3. **Canonical address (C13):** an optional field under "Search engines and sharing" on pages, news and collection items with
   item pages; an absolute http(s) address or a path on the site, anything else refused. The page prints one canonical link
   and `og:url` follows it. Canonical addresses from Yoast, Rank Math and SmartCrawl are kept on WordPress import.
4. **Confirmation e-mail text per form (C15):** the Form element's own text for the thank-you e-mail, shown while the
   confirmation is on; empty keeps today's text from "What happens next", "We reply within" and "Who replies".
5. **Link picker in the text editor (U6):** one field for an address or a search that suggests pages, news, collection item
   pages, files, language versions, anchors on the builder page, and `mailto:`/`tel:` for a typed e-mail or phone number;
   arrows and Enter pick. In the large editor and the builder Text element.
6. **Lists and quotes (U7):** numbered list and quote in the builder's text toolbar (headings stay with the Heading element);
   Word lists pasted into the editor become real nested lists, Google Docs lists stay as they are.
7. **Upload limits (C14):** System status says how to raise the limit on this server (`.htaccess`, `.user.ini`, `php.ini` or
   the hosting panel); the installer and a button in System status write a `.user.ini` with 16M/20M where PHP reads one and no
   file exists, never lowering a limit. Photos are scaled to 2000 px in the browser before upload, with a note "resized from
   … to …"; a batch too large for one request is split or refused with a clear message.

## 3.21 – builder for non-designers (1 November 2026)

The third release from the CPO and Head of UX audits of 30 October: the builder for people who are not designers. No
migration; `KALETA_DB_VERSION` stays 107. MCP tools, parameters and Czech aliases unchanged; `builder_schema` lists the new
content field type `termin` (`datetime`) for the Countdown target.

1. **Style tab per element (U2, D3):** a map of the style groups each element type needs (`RELEVANT_GROUPS` in stavitel.js,
   checked by unit tests against every element type and group); the rest waits behind "Show all properties". A group that has a
   value on any breakpoint or state is always shown; Spacing opens by default. Nothing is removed from the data model.
2. **Font size (U5):** a select of the scale steps (-1 Small … 5 Title) plus "Custom…"; a custom value is checked in the field
   with the server's `Style::LENGTH_PATTERN` and not saved when invalid. Stored values keep their form.
3. **Overrides across breakpoints (U3):** a dot on a device button when the element has its own values there, a device mark next
   to a field overridden on a smaller screen ("Set on Phone: …", click to switch), and "×" to return a field to the inherited value.
4. **One Visibility row (U4):** "Shown on" Desktop / Tablet / Phone in Advanced replaces the two checkboxes (same stored
   `zobrazeni: none` per breakpoint); an element hidden on the current device is a dashed 24 px strip on the editor canvas with
   "show", and Structure marks it. The public page is unchanged.
5. **Element menu and nesting path (U8):** right-click or Shift+F10 on the canvas or a Structure row – Duplicate, Delete, Copy,
   Paste, Copy style, Paste style, Save as component, Select parent element; a breadcrumb under the panel header selects ancestors.
6. **Keyboard and speed (U16, U18):** Alt+↑/↓ moves an element within its parent, Alt+←/→ out of it or into the container before
   it (listed in the shortcuts help); text typed in the Content field of a Heading, Button or Text reaches the canvas at once
   (only text and b/i/strong/em/u/br/p are drawn early; the server redraw follows).
7. **Small fixes (U9, U19, U24):** a heading's tag is set only as its Level; the group badge reads "Spacing 1"; "Pressed" instead
   of "Press"; the Countdown target is a date-and-time picker (stored as before, "YYYY-MM-DD HH:MM"). The stray "null" under the
   element header (since 3.20) is gone.

## 3.20 – connected admin (31 October 2026)

The second release from the CPO and Head of UX audits of 30 October: the admin's screens link sideways and back, so a
person never has to know where the next screen is. Migration 0107 (`ka_stranky.zmenil`, the person who last edited a page);
`KALETA_DB_VERSION` 107. MCP tools, parameters and Czech aliases unchanged.

1. **Pages list (C1, C11):** tabs All / Published / Hidden / Unpublished changes / Trash with counts (`status=published|hidden|draft|kos`),
   an Edited column (when and who – `zmenil`, filled from the history by 0107, stamped by every edit, publish, import, copy and
   `update_page`; builder autosaves do not stamp it, the sitemap's `lastmod` stays honest) and a Language column where language
   versions are on; the newest edit first, subpages under their parent. The dashboard tiles open the matching tab; the installer
   stamps the starter pages so "Recently edited" is not empty on day one.
2. **Enquiry → form → page (C2):** the enquiry detail says "From the form *X* on the page *Y* – Open in the builder · Page settings"
   (`Admin\EnquiryOrigin`: the stored element id, else the form by name, else the only form; item templates, pop-ups and site parts
   too); the builder honours `#element=<id>` and selects the element. Statistics rows that name a page get an "edit" link.
3. **Collections (C5, C16):** the items screen carries the listing page the preset made ("Listing page: /team – hidden · Edit in the
   builder · Publish · Add to the menu"), the creation message points there and the empty state no longer sends people to build
   a second list. The testimonial request on an enquiry offers "Create the References collection" when the site has none.
4. **News (C19, C20):** the category is always shown, read-only with one category, with "Manage categories"; Broken links is an
   entry under Site care (`broken_links`, the same feature and permission as News), News keeps its shortcut.
5. **Menu paths are links everywhere (C4):** `Module::hint()` renders every hint through `MenuPaths` with the modules the person may
   open – Newsletters, Bookings, Pages, Enquiries settings, Transfer, Schedules, News, Fleet, Settings and System status; new paths
   for Enquiries, Pages, Roles, Fleet console, Webhooks, Scheduled runs and Notebook.
6. **One way to connect Claude (C6):** every "How to connect Claude" leads to Claude settings → *How to connect*; the Connections
   box links "Create a personal token – My account". Token and OAuth code untouched.
7. **Builder panels link to the data (U11, U13):** Form → Enquiries and spam protection, Collection list → the collection (or "Add
   a collection"), Business details → edit them, Navigation → the menu, Booking → services and people – only where the person may
   go (`BuilderActions::dataLinks`); a component instance offers "Edit this component (changes everywhere)"; the component
   builder's settings link is "Component name and properties".
8. **Small dead ends (C22, U14):** provider documentation links in Integrations have names; Media "Used in" lists the pages and items as
   links; the cookies tab prefills the privacy-policy page and links it; Site audit links the Notebook; Whistleblowing adds the
   form to the footer menu with one click; the dashboard's enquiry status is its own column; one name "Sections library".

## 3.19 – per-language addresses for every site, collection icons (released 26 October 2026)

Owner decisions of 21 and 22 October 2026: no physical renames of tables or columns to English ("it doesn't matter to most
users"), so the rest of the 4.0 contract ships as a normal 3.x release instead of a major with a release candidate.
Migrations 0104 (collection icon), 0105 (plain lookup keys on `seo_link`) and the data migration 0106 (the highest of the
release); `KALETA_DB_VERSION` 106. MCP tools, parameters and Czech aliases unchanged – one optional parameter, `icon`.

1. **Addresses unique per language on every site** (docs/design/4.0-data-model.md §3 step 2). Migration 0106 makes on
   each site the checks "The same address in every language" made (the per-language keys `(jazyk, seo_link)` of pages,
   news, news categories and tags exist – a missing one is added, which fails only when two rows of one language share a
   slug), drops the global keys and writes `slugs_per_language = 1`. Fresh installs: the setting on, `schema.sql` without
   the global keys; 0105 adds a plain key on `seo_link` (lookups in any version keep an index). **A site that cannot
   switch stays exactly as it is** (setting `0`, global keys, tags not split): the reason goes to `slugs_switch_failed`
   and the event `slugs.per_language_failed`; System status (Database → Addresses in every language) warns with the shared
   addresses or the database's message and what to do; Settings → General shows the reason and offers the switch, which
   runs 0106 again (`Slug::enableEverywhere`). **The switch is never offered to switch off** – a site that is on has no
   field; the code of 3.18.x honours the setting, so a rollback to 3.18.3 needs no global keys. `Slug::switchPerLanguage`
   stays (export import, the documented manual schema rollback). The unit-test guard on slug lookups without a language
   also reads the English placeholders, and the site audit looks tags up in their own version.
2. **Tags per language:** in the same migration, only where slugs became per language – a tag used by news items of
   several versions becomes one tag per language, the news re-linked to the tag of their own language. The rule: the tag
   keeps its row (id, description, image) in its own language when news of that language use it, otherwise it moves to
   the language with most of its news (a tie: the smaller code); each other language gets the existing tag with that slug
   in that language, or a copy (name, slug, description, image); languages in code order, so a second run changes nothing.
   Event `tags.split`. Tag pages answer only in their own version; merging stays within one version (its redirect carries
   the language prefix); the editor's tag suggestions are distinct names. Tags are in neither the sitemap nor the feeds.
3. **Redirects by the exact address** (§1.3): the front end (paths, `?p=`/`?lang=`), the site audit, the broken-link check
   and the migration report look redirects up only by `source_norm` (exact, `utf8mb4_bin`); every writer fills it (Redirects,
   the admin form, pattern rules, CSV/MCP, the Kaleta import) and the job `redirect_sources` catches a row written otherwise.
   0106 normalises every remaining row first. Groups that counted as one address under the Czech collation are reported –
   nothing is deleted: the event `redirect.collisions` (count and the first ten), System status (Database → Old addresses
   of redirects, warning with the groups and a link to Redirects) and Ready for 4.0. Within a group a visitor gets the
   row stored exactly as typed, else the oldest.
4. **An icon per collection** (owner, 22 October): column `ka_kolekce.icon` (NULL = the list icon of 3.18.3), chosen in
   the collection's settings from the built-in icon set (`Builder\Icons`, a grid of radio tiles without a script), shown by
   the collection's item in the left menu and in the list of collections. The settings show a short selection first (the
   list icon and eleven that suit collections – `Collections::ICON_SHORTLIST` –, plus the chosen icon) and the rest under
   "More icons" (`<details>`, open by itself when the chosen icon is one of those; owner, 25 October). MCP `create_collection` / `update_collection`
   `icon` (the English name – home, car, people… – or the stored key; `""` = the list icon; anything else refused with the
   list), `list_collections` returns it. The site export carries it, the import keeps only a key of the set.
5. From the 3.18.3 review: the choice-field filter re-checks the field key against `KEY_PATTERN` where it becomes SQL
   (`Builder\Collections::jsonField`, also `Core\Calendar`, `Core\Documents` and the iCalendar route – N3183-1); a user
   held at the required two-factor gate gets My account without the module menu, the collection links and the quick
   search (N3183-2).
6. **Privacy template** (N3182-7, owner 22 October): the privacy policy made at installation, in every visitor language
   it is translated into, says that a store locator set to "Load the map at once" sends the visitor's IP address to
   OpenStreetMap when the page opens, before consent – worded so that it applies only then. A policy made later from the
   template has the paragraph when a published build uses the option (`Core\Privacy::mapAtOnce`); the record of
   processing lists it too.

Export format 3 stays available on request, not the default.

**Rollback to 3.18.3** (tested with the 3.18.3 code on a 3.19 database): pages, news, categories, tags and redirects work,
sign-in and MCP `list_pages` too. Limits: 3.18.3 ignores the icon and the plain keys; its tag pages prefer the version's
own tag (as 3.19 does); it finds redirects by `z_adresy` under the Czech collation again (the groups in the collision
report answer as before 3.19, e.g. /café to the target of /cafe); a redirect it writes has no `source_norm` until the
3.19 job fills it after updating again. 3.18.3 still offers "The same address in every language" in Settings → General and
can switch it off while no slug is shared; back on 3.19 such a site stays off, and System status asks to switch it on again
(0106 has run, so nothing does it by itself).

Audited before release (N319): 0106 never switches a site that was on back off when it fails there – the failure is
recorded, System status and Settings → General say what to do and saving General runs it again (N319-1); a redirect whose
old address differs from a saved one only in accents (`café` / `cafe`, one row under the Czech collation until 4.0) is
refused with the saved one named in the admin form, MCP `save_redirect` / `save_redirects` and the CSV import, the daily
job skips it, and an automatic writer (slug change, imports) takes the row over with the event `redirect.replaced` instead
of silently retargeting it – letter case alone stays the same redirect (N319-2); Settings → General runs 0106 under the
migration lock with a time limit and turns a database error into the form's message (N319-3); the tag split relinks one
tag per transaction with explicit duplicates instead of `INSERT IGNORE` (N319-4); 0106 gets 300 s on a web request and a
redirect row without `source_norm` still answers and is filled on the way (N319-5); `stav.json`, the heartbeat and the
monthly report carry no database message and only the number of colliding redirect groups (N319-7); `create_collection`
with a preset checks `icon` first (N319-8); the store-locator check reads collection item templates of every language and
category templates (N319-9); the draft-look bar is hidden at the two-factor gate (N3183-2). Accepted: N319-6 (a visited
path longer than 255 characters matches a stored 255-character source; the migration report names the oldest row of a
collision group). Also fixed: the whistleblowing channel deleted a day's sent-report rows as they were written in the
last hour of the 25-hour day of the clock change, so the daily limit did not hold then (`Whistleblowing::forgetBefore`).

**3.19.1 (30 October 2026):** the open findings of the daily security audits (19–29 October).
- **N88:** an update rollback that cannot put a file back (full disk, a file of another owner) no longer deletes the
  originals and reports success: the set-aside folder stays, the event `update.restore_failed` names it and the files, the
  maintenance page stays up until a person fixes it (`storage/udrzba.lock` with a mark, honoured however old), System status
  shows it, and the admin message and the background job's e-mail say how many files, where they are and which version
  to upload over FTP.
- **N75:** each step of a sign-in (password, code, passkey) starts a new form token; a password change keeps it, so open
  tabs still save.
- **N76:** a redirect drops tabs, newlines and other control characters before the protocol-relative check, as browsers do;
  the admin "back" address refuses them.
- **N78:** builder anchors skip the ids the site's scripts look up (`gtag`, `grecaptcha`, `poptavka`, `l`, `datalayer`… –
  the list texts have had since 3.15); a stored one is not written when the page is rendered.
- **N79:** MCP `import_enquiries` keeps an enquiry's page only as `/…` or `http(s)://…`; the enquiry screens link only such a page.
- **N80:** the FTPS off-site copy goes through cURL and checks the server's certificate and name (PHP's FTP extension
  cannot); a self-signed certificate is refused with a clear message. Only where PHP has no cURL with FTPS does the
  extension remain, and the Backups tab warns that the certificate is not checked there.
- **N81:** every connection drops `NO_BACKSLASH_ESCAPES` from its session `sql_mode`; a backup without tables fails
  instead of being "ready", and an empty backup is refused at restore.
- **N82:** restoring and deleting a backup are written to the change log and the events (`backup.restored`,
  `backup.deleted`) – the restore's record after the restore, into the restored database.
- **N83:** the installer writes `config.php` with mode 0600 (0640 where PHP is not the owner of the site's folder); System
  status warns when everyone on the server can read it and fixes it with one click where PHP owns the file.
- **N84:** **Make a new signing key** (Settings → Backups and updates) replaces `secret_key` and so withdraws every shared
  preview link, gated download link, unlocked protected page, open visitor form and clipboard signature; the confirmation
  lists them, the change log and the event `security.signing_key_rotated` record it. While the encryption key is still in
  the database, the stored secrets are encrypted again under the new key in the same transaction.
- **N85:** the `install.sql` guard of add-ons checks the whole statement: a second statement after a semicolon on the same
  line (or a `/*! */` comment) is refused before anything runs.
- **N86:** `.htaccess` refuses an add-on's PHP in `public/` also with path info (`run.php/x`) and a double extension, and
  serves nothing in `public/` but an existing file (MultiViews cannot pick `run.php`); the development router and
  `nginx.example.conf` refuse the same. A customised `.htaccess` gets it in `.htaccess.kaleta-nova`, and System status says so.
- **N87:** switching an add-on on or off names the add-on and the direction in the change log; switching off records
  `addon.disabled`.
- Tests: the builder check of 3.6 UXA-12 and the whistleblowing tools/list check in `tools/test.sh` really run now.

Unchanged by owner decision or accepted: N3182-7, N318-4, N318-5, N315-9, N39-4, N37-4, S6.

Pre-release review (N3191): a new signing key reads the key in force under a lock inside its transaction and stops if a
stored value would turn unreadable (two rotations at once could lose the sealed data, N3191-1); the previous key is kept
(`secret_key_previous`) and opens a value a request sealed in that moment while the encryption key is still in the database
(N3191-2). The update puts a file on the rollback list before copying it, so a truncated copy comes back (N3191-3); the mark
of a rollback that left files behind is cleared only by an update that completes, and the Backups tab says so (N3191-4);
the mark is written before the rollback starts and a failure to write it is said (N3191-5). Forms and bookings return to
the anchor they render, never a reserved one (N3191-6). The `install.sql` guard also refuses `/*M!` and any `SELECT`;
the session `sql_mode` drops `ANSI_QUOTES` (and `ANSI`) too (N3191-7). The installer sets `config.php` only to 0600, where
PHP owns the site's folder – 0640 only from System status, with a warning about the FTP user (N3191-8). FTPS uploads end when
they stall instead of after 300 s (N3191-9). The `sql_mode` statement runs on its own and a host refusing it keeps the site
up (N3191-10). The signing key's confirmation also names share images, the whistleblowing limits, restored backups and that
Claude connections are not affected (N3191-11). The browser test tolerates Chrome 156's report of an inline handler parsed
in the paste cleanup's inert document (nothing runs).

**3.19.2 (31 October 2026):** the first fixes from the CPO and Head of UX audits of 30 October (`kaleta-audity/cpo-admin-2026-10-30.md`,
`ux-builder-2026-10-30.md`); the rest of their Top 15 is planned as 3.20–3.23.
- **U1:** "Save to my sections", "Save as component", a shared class saved, renamed or deleted from the panel and the
  writing assistant in the builder work again. From 1.4.0 (28 September) the builder's script sent `name`, `prompt` and
  `instruction` while the server read `nazev`, `zadani` and `pokyn`, so every such request answered "missing"
  (`BuilderActions::postEither`, `Components::actionFromElement`). The browser test now saves a section, a component and a
  class from the builder, so a renamed key cannot pass again.
- **C7:** opening a module whose feature is switched off (Bookings, Fleet, Newsletter…) says "The feature “…” is switched off –
  switch it on in Features" with the path as a link, instead of "You do not have access to this module" (`Kernel`, the
  error view renders menu paths).
- **C3:** the screen is called Integrations everywhere: the Statistics empty text, the Search Console and Enquiry-sheet
  messages and the Google reviews placeholder said "Administration → Connections", a menu entry that does not exist; the
  path is a link (`MenuPaths`: Administration → Integrations, Integrations, Features).

## 3.18 – know whether Claude is connected (released 20 October 2026)

The owner: the connector to Claude is essential – the admin must say whether there is an active connection, and say so
when there is none, so nobody writes to Ask Claude while nothing picks the requests up. MCP is pull-only: the site knows
whether a connection exists, when Claude last called and whether a scheduled run picks requests up – not whether Claude
is "online".

1. **Reliable last call**: every MCP call that is served also stamps the refresh row of its OAuth connection (at most once
   a minute) and a refresh carries the last call over to the new pair – before, a connection idle for over an hour lost
   it (its access row expires and is cleaned up), so Claude settings, My account and the 60-day hygiene check showed live
   connections as unused. `Core\ClaudeConnection::status()`: state off | none | idle | active (a call within 7 days;
   recent within 24 h), pickup automatic | manual | stalled (a `requests` schedule that missed or failed its last run, or
   is more than 6 hours overdue), the earliest end of a connection (expiring within 14 days), new requests waiting.
   `AskClaude::connected()` now means "a valid connection exists now"; `claude_first_used` stays as history, and revoking
   every connection shows "Not connected" (and the Connect Claude card) again.
2. **The top bar of every screen** (for whoever may use Ask Claude or Claude settings, not in the public demo): Claude
   connected (last call) / Claude idle / Claude: requests wait (or scheduled run stopped) / Claude not connected – words,
   not colour alone (disc, diamond, ring); on a phone a dot with the words for screen readers; a link to Claude settings.
3. **Ask Claude entry points** – the dashboard box, a new request, "Ask Claude to translate it", a blueprint for Claude:
   without a connection a warning and **Save for later** instead of Send; manual pickup and a stalled run say so; the
   flash after saving says when Claude will see the request. The Requests list has the same status line and highlights a
   new request waiting over 48 hours while nothing picks it up.
4. **Claude settings** open with a status panel: state, last call, how requests are picked up, when the first connection
   ends, and the next steps (connect, set up a scheduled run, reconnect before it ends).
5. **System status** "Claude connection": a warning when new requests wait and Claude is not connected or the scheduled
   run does not run, or when a connection ends within 14 days. MCP `get_health` adds `claude_connection` {state,
   last_call, pickup, expires}.
6. **Fleet**: heartbeat key `claude_connection` (bounded by the console: enum values only, moments 1970–2100), attention
   `claude_not_connected` / `claude_run_stalled` when new requests wait, the site detail, an inbox row to the site's Claude
   settings, `list_sites` gains the state. A heartbeat from before 3.18 works as before.
7. **Pre-release security audit** (N318-1 … N318-5): a call is stamped only after the two-factor check and every other
   refusal, and only connections that can call count – of an account that is not blocked and meets the site's
   two-factor requirement (a connection whose every call is refused shows "Claude not connected", N318-1). Migration 0102
   adds `ka_api_tokeny (druh, expirace)` and `ka_oauth_rotated (rotated_at)` for the status queries, the schedule loop is
   one query, and OAuth refreshes are limited to 30 per connection (client + user) an hour – over it `429 slow_down` with
   `Retry-After`; the refresh token stays valid (N318-2). The last call comes from live connections only, and a
   disconnect, a revocation, a password change or reset and a deleted account delete the connection's rotation records
   (N318-3). Staff seeing the last-call time and the heartbeat's last call stay as they are (owner decisions, N318-4/-5).

Open: the header chip has no "expires soon" state (Claude settings and System status say it); no menu badge on the
Claude hub.

**3.18.1 (21 October 2026):** builder dialogs (Published versions, Share, Comments…) live on `<body>`, outside `.st`: with the
system in dark mode and the admin switched to light their buttons were white on white. The manual theme also sets
`color-scheme`, the dialog controls inherit font and colour, and a browser-test step checks both mismatches.

**3.18.2 (22 October 2026):**
- **Security (CodeQL #32, #42):** pasted HTML in the text editor was parsed in the admin page itself, so a pasted
  `<img onerror>` ran before the cleanup removed it. It is parsed in an inert document now; `href`/`src` drop `javascript:`,
  `vbscript:` and `data:` also behind tabs or control characters; `<mark>` survives a paste. The builder's inspector shows
  text typed on the canvas through the same cleanup, and the booking widget writes its messages as text (#38–#41). The
  other CodeQL and Semgrep alerts were dismissed on GitHub with their reasons (false positives, development and release tools).
- **Dashboard (fysiomed.cz):** a path-traversal probe in the 404 log no longer crashes the dashboard under `open_basedir` –
  `Audit::pathResolves` checks the media/image prefix and rejects `..` before `is_file`, and `NotFound::BOTS` treats `..`
  segments and `@fs/` as probes.
- **Site moves and front end** (found while moving the owner's sites): a heading for the news list (`news_title`); forms with
  several recipients labelled as such, styled consent and file fields, `:user-invalid`, the privacy link says it opens a new
  window; the phone menu dims the page and its button turns into a cross; a navigation can split the menu around a centred
  logo; the store locator is a map with a side panel (search label, "Nearest to me" as a location icon, markers in the site
  colour); category filter buttons on a collection list; the site import keeps the last line and redirects to the home page;
  WordPress news redirects use the public slug; emoji addresses survive a site move; the migration report counts forms and
  images inside components and item templates; the home page of a language version is no longer an orphan.

Audited before release (N3182): the paste cleanup empties every frame and does its clean-up on the nodes (a frame's raw
text could be joined into a real `</iframe>` by the old regular expression), keeps a pasted frame only from the services
the front end embeds, `rel` only with safe values (`noopener` with every `_blank`), and the link dialog uses the same
address check; every builder clipboard envelope goes through the server, which keeps Custom HTML only in a copy this site
signed, and the layer tree reads element text in an inert document; long `/media/` paths no longer crash Site audit under
`open_basedir`; the migration report follows each component once (cycles). OpenStreetMap on "map at once" stays as
labelled (owner decision, N3182-7). A second review found no bypass of the new cleanup; it closed the rest: only an administrator's copy is signed (N3182-8), image sizes on public pages and in newsletters and the logo check go through `Files::isFile` (N3182-9), a component build given as a plain list loses its code too (N3182-10), and the path cap is strictly below the platform maximum (N3182-11).

**3.18.3 (22 October 2026):**
- **Collections straight from the admin menu (owner's request):** each collection gets its own item in the left menu,
  right under Collections – a direct link to its items, so products or job openings are one click away instead of
  Collections → the collection. On by default for every existing and new collection (migration 0103, column
  `ka_kolekce.admin_menu`); *Show in the admin menu* in the collection's settings leaves one out. At most 8 (by name),
  the rest stay under Collections; the item is current (`aria-current`) on every screen of its collection instead of
  Collections, has the generic list icon (collections have no icon of their own) and no count (nothing in a collection
  waits for someone the way a new enquiry does). Only for people who may open Collections; the quick search lists every
  collection by name. MCP: `create_collection` and `update_collection` take an optional `admin_menu`, `list_collections`
  returns it; the site export and import carry it.
- **Admin list filters:** the language filter of collection items shows the language really chosen (it always showed the
  last additional language), pages and news apply a filter choice at once, and collection items filter by category and
  by each choice field.

## 3.17 – one inbox for all your sites, history, alerts, a report per customer (released 20 October 2026)

The fleet console's tabs: Inbox, Sites, Customers, Fleet reports, Alerts and digest, Shared kit.

1. **Inbox across all sites** (`Fleet\Inbox`, the console's new default tab): one list built only from the stored
   heartbeats and the console's own uptime check – request titles with status and age (new / in progress / done to
   review; counts when the site does not share titles), new enquiries (count), drafts and files waiting for approval (per
   kind of `PendingReview`, `PendingReview::URLS` shared with the dashboard), bookings to confirm, failed updates, sign-in
   attacks and reused tokens, certificate and domain expiring, health errors / failing jobs / no backup, audit findings,
   site down or silent. Sorted by urgency (urgent / waiting / when convenient), then the oldest first; filters kind (with a
   count per kind), site, customer, only urgent. Each row is a plain link (new tab, `rel=noopener`, no sign-in, no token) to
   the right screen of that site's administration. Rows of a site silent for 26 h are marked "possibly out of date"; a 3.15
   heartbeat gives what it has. Cards on a phone. MCP `fleet_inbox` (read-only, at most 200 items, texts marked as written
   on the sites).
2. **Customers** (migration 0100: `ka_fleet_customers`, `ka_fleet_sites.customer_id` + `note`, `ka_fleet_kits.customer_id`;
   `Fleet\Customers`): a customer per site, renamed once for all its sites (renaming to an existing name merges), set on
   the site detail (with the owner's console-only note) or in bulk from the list of sites (`action=sites`, columns Customer
   and Waiting, customer filter). The Customers tab: sites, waiting items, the latest fleet report, rename and "Allow version
   … now" for one customer (`Console::allowNowForCustomer`). A kit version can be meant for one customer's sites
   (`Kit::latestFor` / `announcementFor`). MCP `list_sites` gains `customer` (output and an optional filter).
3. **Daily history** (migration 0101, `Fleet\History`): `ka_fleet_history`, one row per site and day – every 5-minute
   uptime check adds to the day (answered or not, the time to the first byte, `Http::checks`); the hourly job
   `fleet_history` writes the day's status, version, attention and what waited from the stored heartbeat.
   `ka_fleet_incidents` keeps the down periods. 400 days kept. **Trends on a site's page**: uptime and average response this
   month and last month, 90 days as bars (inline SVG with a summary for screen readers and the days as a table), outages and
   versions; also in MCP `get_site` (`trends`).
4. **Alert rules** (Fleet → Alerts and digest, `Fleet\AlertRules`, job `fleet_alerts` every 5 minutes): site down,
   stopped reporting, certificate, domain, update failed, failed sign-ins, requests waiting – on/off and a threshold,
   recipients, quiet hours (default 24). Defaults = the behaviour before 3.17 (down and silent on); `Core\Alerts` no longer
   sends `fleet.site_down`/`fleet.site_silent` itself. **One source of thresholds**: `Console::THRESHOLDS` (silent 26 h,
   certificate < 14 days, domain < 30 days, 50 failed sign-ins in 7 days, a request waiting > 48 h) are a site's attention,
   the alert rules' defaults and the inbox's urgency; when the owner changes a threshold the inbox follows it
   (`AlertRules::thresholds`, also for a rule that is off).
5. **Weekly digest** (`Fleet\Digest`, job `fleet_digest`, off by default): Monday from 7:00, once an ISO week – attention,
   what waits (counts), outages and uptime of the week, versions installed, plain links; each customer's part links to the
   inbox filtered by that customer. Request titles only with `fleet_digest_titles` (off by default).
6. **Monthly fleet report per customer** (`Fleet\Report`, `ka_fleet_reports`, job `fleet_reports` on the 1st from 6:00, 24
   months): per site uptime, outages, versions, days needing attention and why, and the site's own headline counts from the
   heartbeat key `report_summary`. Printed with the 3.16 A4 page, the console's agency branding; view/print, download, make
   now, rebuild. MCP `fleet_report` (month, customer). Not an invoice, no personal data.
   **Grouped by the customer's id** (`ka_fleet_reports.customer_id`, 0 = the sites without one) with the name it had when it
   was made: a renamed customer keeps its archive (the list shows the name now – linked to the inbox filter – and the name
   then); merging two customers moves the reports along; the digest and the reports list the customers in the order of the
   inbox's customer filter, the sites without one last.

Open: a removed site's history goes with it (the stored fleet reports keep it); response time is the console's own view
(time to the first byte from the console), not the visitors'; a forgotten customer's reports stay under its old id and name.

## 3.16 – the monthly report you can keep, what waits across your sites (released 20 October 2026)

1. **Monthly report archive** (owner: a summary of what happened to the site that goes with the invoice – never hours,
   prices or a work log): on the 1st every site stores the previous month (`ka_monthly_reports`, migration 0099, 24
   months, the background job `report_archive`, also without cron). Settings → Reports lists the months: a print-ready A4
   page (the browser saves it as PDF – page numbers, the agency's branding), a download and the e-mail. The report adds
   requests handled and still open, changes by people and by Claude, Claude's sessions and scheduled runs, updates from→to,
   backups, security (counts only), the audit with fixed/new, enquiries by category, bookings, newsletters and what waits
   at month end. Months before 3.16 cannot be rebuilt (the logs are kept 30–180 days); a month can be rebuilt by hand.
   MCP `list_monthly_reports`, `get_monthly_report`.
2. **The heartbeat says what waits for people** (for the 3.17 inbox across sites): Ask Claude requests by status and
   their titles (switchable per site, on by default; e-mail-like text masked), the pending-review counts, enquiries without
   spam, bookings to confirm, security counts, certificate and domain expiry, Claude's runs, how far behind the site is and
   whether 4.0 is available. Never enquiry contents, e-mail addresses, IPs – and no whistleblowing count. The console
   scores the new reasons (requests waiting 48 h, certificate < 14 days, domain < 30 days, bookings, failed sign-ins) and
   shows a Waiting block on the site detail.

Audited before release (N316): one masker for titles and the report (spaced and written-out e-mails, full-width @, phone
numbers – `Core\Redact`), no free text of Claude's runs in the archive, nothing about the whistleblowing channel reaches the
console (problem counts, failing jobs, health texts), the print page escapes CSS strings, a hostile heartbeat cannot break
the console, a rebuilt report says when its open items were counted, moments stored with their offset.

## 3.15 – the bridge to 4.0, the daily audits closed (released 19 October 2026)

History: the rename this release prepared was dropped (see the roadmap, "Path to 4.0"); 3.39 removed
`tools/rename-tables.php` and the Ready for 4.0 blockers, and the bridge in `Core\Db` goes with the next major release.

1. **Both table names** (`Core\Names`, `Db`): a site works on today's Czech tables and on the English names 4.0 renames
   them to, and notices a rename or a rollback by itself (a cached marker; one `information_schema` query only after a
   missing-table error). Migrations rewrite their table names on a renamed database; `tools/rename-tables.php` and a
   test.sh section prove both directions. 3.15 is the rollback target of 4.0.
2. **A separate update source for majors:** 4.x is published in `aktualizace-4.json`, which only 3.15+ reads; older sites
   get 3.15 first. A major is never installed automatically – only by an administrator, after the newest 3.x, a fresh
   backup and the confirmation; the Ready for 4.0 blockers (database server, rights to rename tables) stop it.
   `tools/release.php` writes the major manifest, `check-channel.php` refuses a 4.x in the 3.x manifest.
3. **Update prompt:** 14 days behind the latest release, the dashboard asks to update (no support window – owner).
4. **Counts in the admin menu** (owner's report): new enquiries, bookings to confirm and whistleblowing reports to
   acknowledge next to their menu items; screen readers hear "N new", a phone shows a dot on the Menu button.
5. **Upload staging (N10 closed):** files from a drafts-only Claude connection wait in `storage/staging` – visible to
   signed-in users and draft previews, public when published content uses them or when approved in Media, deleted
   after 30 days. nginx sites need the updated `/media/` block of `system/nginx.example.conf` for previews.
6. **Vault key out of the database (N42, owner):** new installs keep the encryption key of connector credentials and
   whistleblowing cases in config.php; existing sites move it with one button (re-encrypted in one transaction).
   A database restored on another server then also needs config.php.
7. **Instructions for Claude (N44, owner):** still editable over MCP; every change is in the change log with the old and
   new text and the dashboard asks an administrator to check it.
8. **Daily security audits:** N71 (`read_notebook` permission), N72 (site-import media: lower-case extensions, content
   check, case-insensitive header rules – data migration 0098), N73 (SVG comments), N74 (PHP 8.5 response headers),
   N18 (TOTP replay), N19 (tokens revoked when an administrator changes a password), N21 (ids that clobber the page),
   N45, N46 (whistleblowing page CSP), N48 (CSS escapes), N49; N9, N22, N47 were already fixed. Migrations 0097
   (media staging) and 0098 (media/.htaccess).

Audited before release (N315): a live class cannot publish a waiting file, the vault key is written only into the
top-level config array and verified before re-encrypting, 4.0 installs only after a successful check of the newest 3.x,
promotion reads every public place and every waiting file (and runs only after publishing – 34 s → 0.3 s on a large
site), the clean-up never deletes a used file, spam left out of the enquiry count, an atomic TOTP replay check.

**3.15.1 (19 October 2026):** **Hungarian for visitors** (`system/jazyky/hu.php`, found while moving licencepro.hu): the
skip link, menu, 404, search, form messages and cookie bar of a Hungarian site are no longer English. **Menu anchors:**
a link with a fragment (`/#products`) is never the current page – every anchor of the home page used to be highlighted.

**3.15.2 (19 October 2026):** **Several form recipients and a hidden copy** (found on fysiomed.cz, whose enquiries reached
only the site e-mail): the form's notification e-mails take several addresses separated by commas – one message, they see
each other in To – and a new *Hidden copy (Bcc)* field adds recipients that are only in the envelope. `Core\Mail` sends one
message to a list of addresses (`Mail::addresses`, a single invalid address refuses the whole list); with `mail()` the Bcc
header is left to the server's sendmail, with SMTP it never goes out.

**3.15.3 (19 October 2026):** **News text inside a wrapper keeps its spacing:** the build's reset of heading and paragraph
margins also reached the system content in the *Page content* element of the news item, news list and 404 wrappers, so
paragraphs, lists and figures of a news article were glued together. The reset now skips everything inside `.obsah`
(zero specificity kept) and the content looks the same as without the wrapper.

**3.15.4 (19 October 2026):** **Descriptions from HTML as plain text:** a news intro with `&nbsp;` (WordPress content, or any
intro after a Kaleta site import, which stores U+00A0 as the entity) showed `&amp;nbsp;` literally in the meta, og and JSON-LD
descriptions, the JSON feed and llms.txt. One helper `plain_text()` (strip tags, block ends to spaces, decode entities, collapse
whitespace, optional width) now builds every such description – news, categories, tags, collection items, screen mode.

## 3.14 – Ready for 4.0, your own e-mail signature (3.14.1 released 18 October 2026)

History: tables are never renamed (owner decisions of 21 and 22 October and 10 November 2026, see the roadmap, "Path to
4.0"); 3.39 removed the Ready for 4.0 check described in item 2.

1. **Updates:** after a refused install (the source offers a newer version than the one on the button) the screen shows
   the version offered now – before, it kept the remembered one for 12 hours and every click failed the same way (owner
   report from kaletacms.com).
2. **Ready for 4.0 on System status** (`Core\Readiness`, read-only, kept out of `Health::checks`): database server,
   rights of the database user to rename tables, add-ons and leftover layouts writing old table names (a bounded scan
   plus a runtime log, `Core\LegacyNames`), tags used in several languages, redirect sources that will collide once
   compared exactly, slugs shared across languages. Claude reads it in `get_health` (`ready_for_4_0`).
3. **Expand steps for 4.0:** redirect sources normalised in `source_norm` (utf8mb4_bin, migration 0094, filled by the
   job `redirect_sources`); tags get a language (migration 0095, `(jazyk, seo_link)` next to the global key);
   export format 3 defined and read (`Core\ExportFormat`, English keys from `names.php`; written only on request until 4.0).
4. **Every employee copies their own e-mail signature** (owner's idea) in My account, from their Team record – linked by
   e-mail or chosen by an administrator (migration 0096); no Collections access needed, never someone else's.
5. **Spanish blueprints:** all 20 blueprints in Spanish.

Audited before release (N314): hidden Team records linked only by an administrator's choice, an edited redirect
normalised again, the add-on scan robust and bounded, legacy tags kept on a re-save, the future-date warning kept.

3.14.1: a number field of a collection reads as a number in the site's language – {{price}} shows 1 490 / 1,490 / 1.490
and keeps the stored decimals (4.20), {{price_raw}} is the stored value for links and data (found while building the
industry example sites). The update test stops its server's workers (they outlived every run because lsof was not on
the PATH). The 18 industry example screenshots are on kaletacms.com/solutions and in docs/screenshots/examples.

## 3.13 – Spanish admin, Claude's ready-made tasks, a true cookie table (3.13.1 released 13 October 2026)

1. **Spanish admin and installer** (owner request): `admin-es.php`, `admin-es.js`, `install-es.php`, "Español" in My
   account, the installer picks it from the browser. Machine translation – native review welcome.
2. **The connection's ready-made tasks are Kaleta's skills** (owner decision: no plugin directory – Kaleta runs on many
   owners' domains): 15 MCP prompts as complete runbooks (moving a site incl. WooCommerce/Polylang/WPML, launching a site,
   adding a language version, weekly care, newsletter, bookings, compliance check); `weekly_review` stays a read-only
   report; the plugin's skills are generated from the prompts; prompt names are part of the contract.
3. **The cookie table every site generates** names what the code sets: `kaleta` (not PHPSESSID), the consent 6 months,
   the preview cookie and the consent id (found while checking kaletacms.com's privacy policy).
4. kaletacms.com: the claims audit of 13 October fixed on the site (EN/CS/DE), privacy policy and accessibility statement.

Audited before release (N313): weekly_review kept read-only, exact cookie names in the scan, prompt arguments capped, a
non-string MCP name answered as JSON-RPC, the consent id cookie Secure.

3.13.1 (13 October 2026): the "Connect an application" consent screen is styled again – since 3.11 its focused frame
did not load the stylesheet of the option cards, so the access choices were bare radio buttons and run-on text (owner
report from a live site). The choices are one list; the browser test checks the cards.

## 3.12 – WooCommerce moves, sorting by language, time-zone conversion (3.12.1 released 13 October 2026)

1. **fysiomed.eu readiness** (WooCommerce + Polylang, English and Arabic): WooCommerce products become a product catalogue
   (`Core\WpWooCommerce`), product categories become collection categories per language with redirects of the old
   addresses (default or detected base), images in batches of 30, collections with categories delete step by step
   (MySQL 6575), a hidden category goes visible with its first published item (owner decision), Arabic search normalises
   ة/ه and ٱ/ا (news re-indexed, migration 0089), a font warning for scripts the chosen font lacks (`Builder\FontScripts`).
   Measured at 396 products ×2: 28 steps, 847 old addresses, none missing.
2. **The rest of the outside UX review of 3.10:** logo and icon in the draft look, Portuguese and Chinese visitor texts
   with a warning for languages without them, Collection list fields by name, protected pages ticked in a list, the
   WordPress import preview (export language, add-language path), menu changes shown before publishing and "publish the
   menus only", the Form element inspector as one row per field, smaller polish.
3. **The last safe 4.0 steps** (design §1.2, §1.3, §6): alphabetical lists sort by the site language (`Core\Collation`;
   Czech unchanged), token and hash columns compared exactly (`utf8mb4_bin`, migration 0092), `NOW()` replaced by `Core\Clock`
   parameters, and a time-zone change offers to convert saved dates (`Core\TimeZoneConversion`, migration 0093; owner
   decision). The owner's 4.0 answers are in the design doc §8.

3.12.0 was tagged but not published (CI: the MariaDB EXPLAIN check and a slow-runner focus test failed); 3.12.1 keeps the
token columns in `utf8mb4_bin` (no conversion, no error 3988 for a non-ASCII value), and the inspector keeps the focused
field when it redraws.

Audited before release (N312): a time-zone conversion starts once even with parallel submits, out-of-range dates never
stall the background jobs, categories written by a drafts-only connection wait for review, imported redirects are always
literal, the import state is never written empty, category parent cycles are broken.

## 3.11 – Arabic, drafts by default, no invented content (released 11 October 2026)

1. **Right-to-left languages** (owner decision 11 October 2026: fysiomed.eu keeps Arabic; design §5): Arabic as a site
   language with `dir="rtl"`, logical CSS properties, mirrored arrows and swipes, bidi isolation of inserted values and in
   admin lists, an Arabic visitor dictionary (native review welcome), Arabic search, Arabic WordPress import, RTL e-mails,
   readable Latin slugs for Arabic titles (`page-<id>` when nothing transliterates). Lines split as UTF-8 (byte 0x85 is
   part of Arabic letters).
2. **Outside UX review of 3.10** (Claude/kaleta-ux/ux-2026-10-11-3.10.md, UX310-1…30): new Claude connections default to
   "Drafts only – you publish" (owner decision); starter sites use visible placeholders and the pre-publish check, the
   Site audit and Claude report sample content; translating a builder page copies its build; System status and Backups
   and updates agree; truthful preset messages; a visible page title field; wording fixes.
3. kaletacms.com: the homepage design-system demo shows plain labels instead of token names.

Audited before release (N311): robots.txt rules kept when the file is not UTF-8, an application's strongest access shown,
drafts as the fallback of the consent and token forms, bidi controls dropped from RTL e-mails.

## 3.10 – lighter Claude connections, regional languages, fresher updates (released 11 October 2026)

1. **Essentials tool set** (owner plan, item 1): a new Claude connection can list 36 essential tools (about 49 KB instead
   of 155 KB for all 136). `find_tools` finds the rest; three runners run them – `run_read_tool` (reads inside the site),
   `run_tool` (drafts and changes), `run_destructive_tool` (removing, sending, reaching outside; Claude confirms first) –
   through the same access, guardrails, change log and undo. Chosen on the consent screen, switchable in My account;
   existing connections keep all tools (migration 0085).
2. **Safe steps towards the 4.0 data model** (design §2, §4, §6): English table names next to the current ones
   (`system/sql/names.php`, `Core\Names`, undo included), `Core\Clock` and a System status check that the site's time zone,
   PHP and the database agree, regional language versions (en-GB, de-AT, pt-BR, zh-Hant).
3. **Update freshness** (N39-7, N39-8): a site refuses older or wrong-channel update information, does not remember dates in
   the future, warns after 60 days without fresh information and can forget what it remembered.
4. **Community showcase** on kaletacms.com: real sites only, submitted through a form and checked by hand.

Audited before release (N310): runners split by what they can do, the channel bound before update information is
remembered, English table names journaled for undo, MCP keeps working if migration 0085 has not run.

Fix:

5. 3.10.1 (after the daily audit): the translation overview (Pages → Translations and `translation_status`) shows each
   person only what their own page, news and collection lists show (N33); records of replaced Claude refresh tokens are
   kept 30 days instead of up to a year, still enough to detect a stolen token (N39-5).

## 3.9 – migration III (released 9 October 2026)

What the owner's multilingual WordPress sites need before they move, and the first 3.x steps of the 4.0 data model.

1. **The same address in every language version** (4.0 design §3 step 1): Settings → General, "The same address in every
   language" lets a Czech and an English page, news item, category or collection item share a slug. Off by default (no
   change for existing sites); switching it on drops the global unique keys for that site, switching it off is refused
   while versions share a slug. Migration 0083 also widens every language column to `VARCHAR(35)` ascii (§2 step 1), and
   every language pattern goes through `Core\Language`.
2. **Polylang and WPML imports:** a WordPress export arrives as linked language versions – pages, posts, categories,
   collection items and menus in their own version, translations linked, missing languages added, old `/en/…` and
   `?lang=` addresses redirected, and slug clashes listed in the report when slugs are not per language.
3. **Cookie bar per language (UXM-11):** the text and the policy link of the cookie bar can differ per language version.
4. **Mail services in Settings → Mail:** Brevo, Mailgun, Amazon SES, Postmark, SendGrid, MailerSend, SMTP2GO, Mailjet or
   Mandrill fill the server, port and encryption, say what the user name and password are, and which DNS records to add;
   an existing configuration stays as it is.
5. **English query parameters** (PR #16 by czepter): Kaleta writes only English parameter names; the old Czech ones stay
   as aliases (`Request::LEGACY_QUERY`), so links in e-mails, shared previews, bookmarks and cached forms keep working.
6. **Signed update manifests v2** (N38-3, N37-4): a second signature covers every field a site acts on – the channel,
   the PHP requirement, the address and the changes; the v1 signature stays for sites up to 3.8. A 3.9 site also reads the
   PHP requirement from the signed package itself before writing a file.
7. **Claude connections last a year:** an OAuth refresh token lives 365 days, renewed with every use (owner decision).

Audited before release (N39): a new password ends the user's Claude connections, a multilingual import adds language
versions only when asked, the WordPress header has a memory cap, and switching per-language slugs off never ends half-done.

Fix:

8. 3.9.1: the phone menu of the Navigation element keeps its rows close together (the bar's gap belonged to wide screens) and
   every submenu arrow in the same place; "Support Kaleta" in the admin footer, the README and the GitHub Sponsor button lead
   to Buy Me a Coffee (https://buymeacoffee.com/Kaletacms).
9. 3.9.2 (security, after the daily audit of 10 October 2026): a Kaleta export can no longer place a media file with a script
   extension inside its name (photo.php.jpg); media/.htaccess and the nginx example block such names, migration 0084
   brings the new media/.htaccess to existing sites (N67); the nginx example closes extensions/ outside public/ (N68).
   With it the fixes found while moving a real site (SVG colours, relative media, {{obrazek}}, collection checks, max
   width, links in dark bands, hidden categories) and presets written in the site language.

## 3.8 – reach (released 9 October 2026)

The fourth release of the 30-day plan: Kaleta where Claude users look, and a calmer update rhythm for those who want it.

1. **Ready for the Connectors Directory:** every MCP tool has a human-readable title and the hints a client needs
   (read-only, destructive, idempotent, open-world – the open-world list now by English name, so a Czech alias gets the
   same hints); the server introduces itself with a title, website and icon. Additive only: names, parameters, Czech
   aliases and the read-only/destructive hints are unchanged, and the contract check now refuses any change to them.
   OAuth accepts a loopback redirect on any port (RFC 8252), as Claude Code needs. `docs/connectors-directory.md` is the
   submission package, `docs/server.json` the MCP registry entry.
2. **Release channels (D3):** Settings → Backups and updates offers Latest (a minor every week, the default for every
   site) or Stable (security fixes, a new minor about once a month). Stable reads a second signed manifest
   (`aktualizace-stable.json`), never offers a downgrade and says when a site is ahead of it; System status, the
   monthly report, MCP and the fleet heartbeat name the channel. `tools/release.php --channel=stable --package=…`
   publishes it.
3. **Limits before parsing:** every place that parses HTML, SVG or XML first checks size (5 MB), nesting (512), elements
   (50,000) and attributes (256) in one linear pass (`Core\HtmlLimits`), on every PHP version. Oversized input is
   refused with the measured value – in the admin, over MCP and in import reports – and never passed through.
4. **Kaleta for Claude:** a plugin with five skills (migrate from WordPress, launch a site, weekly care, set up bookings,
   compliance check) in `integrations/claude-plugin`, built by `tools/build-plugin.php`; a unit test keeps every tool
   name in the skills real.

Audited before release (N38): the HTML pre-scan is linear on every input, the check and the parser always read the same
UTF-8 text, a loopback OAuth port is a plain number, and the weekly-care skill prepares live edits for approval first.

## 3.7 – migration II (released 9 October 2026)

The third release of the 30-day plan: what the owner's first five sites need before they move from WordPress.

1. **PHP 8.3:** the minimum drops from 8.4 to 8.3 (`KALETA_MIN_PHP`). On 8.3 Kaleta loads its own HTML5 parser,
   serializer and selector engine (`system/compat`, `Kaleta\Compat`) behind the PHP 8.4 `Dom\` API; 8.4 and newer use
   PHP's own. Release manifests carry `min_php`, and a site is never offered a release its server cannot run.
2. **Many items at once:** CSV/JSON item import with a preview (up to 5,000 rows, images fetched afterwards, everything
   hidden), `save_collection_items` (up to 200 items a call, dry run), and the site import up to 3,000 addresses with
   robots.txt and a pause between requests.
3. **Collection categories:** nested categories with landing pages of their own, a Category page template in the
   builder, the Collection list of categories, a Previous / next item element, and a per-form attachment limit.
4. **English system addresses:** `/tasks`, `/subscription`, `/form`, `/consent`, `/conversion`, `/status.json`; the
   Czech addresses stay as aliases.
5. **Safer by default:** batch tools and imports count every row against Claude's hourly change limit, reserved before
   the call so parallel calls cannot overshoot it; no page or item can take a system or category address; robots.txt,
   sitemap and import-file limits; anchored identifier patterns all use `/D`.
6. The 4.0 data model is designed (`docs/design/4.0-data-model.md`); building it follows the 30-day plan.
7. PHP 8.3 with the per-function JIT (`opcache.jit = 1235`) crashes on builder pages – an engine bug of 8.3; System status
   names that mode and asks for the default `tracing`. The compat parser avoids the `SplObjectStorage` methods PHP 8.5
   deprecates.

## 3.6 – migration I (released 8 October 2026)

The second release of the 30-day plan: what moving the owner's WordPress sites needs first.

1. **WordPress import over MCP** (`import_wordpress`): Claude imports a WordPress export (uploaded privately, from an
   address, or from storage/import) in resumable batches; everything arrives hidden; WordPress **menus** come into the
   draft look with links to the new addresses; authors map to users with the same e-mail; pages laid out with
   Breakdance, Elementor, Oxygen or Divi are reported. The admin import and MCP share one code path, and the admin can
   import everything hidden. Redirects never take over an address the site already uses.
2. **Redirects for migrations:** prefix and wildcard rules (`/blog/*` → `/news/*`), **410 Gone**, a CSV import with a
   preview (up to 5,000 rows, Excel and the WordPress Redirection plugin), and `save_redirects` for up to 500 rows a call.
3. **Header and footer variants by rule:** for news items, the news list, items of chosen collections and pages under a
   parent – not only for listed pages.
4. **Dark mode you can read:** primary and secondary colours of their own in dark mode, computed for contrast and
   adjustable; the readability check covers links on surfaces and the focus ring.
5. **Menus for touch and keyboard:** submenus are real disclosures (tap on tablets, Enter/Space/Esc), the phone menu is an
   accordion.
6. **Builder pack:** a one-line bar for unpublished look changes and "Save and publish menu", a heading level control and
   no second H1 from ready-made sections, a compact top bar, an image field with a thumbnail, and the inspector follows
   typing on the canvas.
7. "Support Kaleta" in the admin footer leads to kaletacms.com/why-free.

Fix:

8. 3.6.1 (security, after the audit of 9 October 2026): the SVG upload cleaner checks every attribute – two attributes
   sharing a local name (`onload` and `x:onload`, `href` and `xlink:href`) let the second one through unchecked.

## 3.5 – the first hour (released 8 October 2026)

The first release of the 30-day plan: what a new owner meets in the first hour, from the UX review of 8 October 2026.

1. **No empty live pages:** a new page with nothing to show (from a template, or over MCP) stays hidden and out of the
   navigation until its first content is published, then goes on the site as chosen; a publish date wins.
2. **Connect Claude first:** until Claude has connected, the dashboard leads with the address (with a Copy button), three
   steps and a warning when the site is not on HTTPS; the address has a Copy button wherever it is shown.
3. **Bookings set-up:** a three-step card (person, service, a Book page), Mon–Fri 9–17 for a new person on a site without
   opening hours, and a warning when visitors would find no free time in the next 14 days. **Hours per service** for one
   person (#24, Christian).
4. **Site appearance:** the preview shows the saved draft look; look changes read "Modern sans-serif → Rounded", with
   colour swatches.
5. **English everywhere it should be:** about fifteen Czech leftovers in English installs fixed (home page address,
   examples, a mail error, the news address), no country claimed unless set, and a check for Czech text in PHP sources.
6. **Cookie bar:** compact on phones (147 instead of 340 px), reached right after the skip link, never hides the
   keyboard focus; the categories really stay behind Settings; a descriptive link text.
7. **Accessibility and speed:** the accessibility toolbar opens above its button, valid Countdown and footer markup,
   SVG logos with a size, the first image of a page loads first; axe runs in the browser test.
8. **Navigation:** "Also on tablets" puts a long menu behind the button up to 1023 px.
9. **Tests and CI:** the site's clock instead of the database clock, pinned scanner images, no more flaky pipes or
   leftover servers; "Writing tests that pass in CI" in CONTRIBUTING.

## 3.4 – contributions from the community (released 8 October 2026)

The first release with pull requests from an outside contributor, Christian (czepter), each reviewed, tested and completed:

1. **Configurable news address** (#11): `/blog`, `/aktuality` or any slug instead of /novinky or /news, with 301s from the
   old addresses and from earlier slugs, redirects that keep working under the slug, and the system addresses reserved.
2. **Preferred URL form** (#19): without a trailing slash, with one, or .html – the other forms redirect; Claude's
   connection, OAuth discovery, the cron and links in e-mails are never redirected.
3. **German informal address** (#21): du alongside Sie, chosen separately for the admin and for the website.
4. **Tentative bookings** (#22): a service can require the provider's confirmation – accept, decline with a message or
   propose other times; the slot is held meanwhile.
5. **Claude in English** (#13): MCP results, summaries, server and OAuth errors are English on every site.

Fix:

6. 3.4.1: the builder's Add panel inserts elements again, by click and by drag (broken since 1.4.0: a new element was
   built under keys the builder does not read); moving an element into another section works again too.
7. 3.4.2 (security, after the audit of the 3.4 contributions on 8 October 2026): the preferred URL form (#19) could be
   used as an open redirect (a request for //host/… was sent to another site); the booking tools that e-mail the customer
   (confirm_booking, propose_booking_times) stop at the "no deleting" guardrail for Claude; choosing a proposed time twice
   no longer sends a second confirmation.

## 3.3 – blueprints for more kinds of business (released 5 October 2026)

1. **Twenty blueprints:** next to the six of 2.11 – a software / SaaS company, an agency, IT services, a law firm,
   accountant or consultant, a real estate agency, a garage, a photographer or creative freelancer, a restaurant or café,
   a hotel or guesthouse, a shop or showroom, a beauty or wellness salon, a gym or studio, a language school or course
   provider, a non-profit or club. Each asks, tracks and checks – it never invents prices, clients or legal facts.
2. **Four ready-made collections** they need: pricing plans, a food and drink menu, rooms and accommodation, property
   listings.
3. **For any other business:** the prompt `draft_blueprint` – Claude asks the owner, drafts a manifest, shows it and applies
   it only when the owner agrees; the Blueprints screen sends the same request to Claude, and `get_blueprint` lists what a
   manifest may contain.
4. **The Blueprints screen** groups them by kind of business (Services and trades, Health, sport and learning, Food and
   stays, Shops and production, Software and agencies, Public and non-profit), has a search and asks before applying.
5. 3.3.1: each card of the pricing plans has a "Choose this plan" button to the plan's link (none when it has no link).
6. 3.3.2 (security, after the audit of 6 October 2026): imported content and the sanitizers never turn attribute text into
   markup and imported pages never become Custom HTML; user attributes cannot take over the site's script hooks; a fact
   used as a link is checked as a link; add-on tokens are filled only in authored content; gtm_id and Matomo are no
   longer settable over MCP; whistleblowing reports are rate-limited and erased personal data leaves the undo journal;
   smaller hardening of guardrails, page passwords, extensions/, the fleet, add-on tools, updates and admin tokens.
7. 3.3.3 (security, after the audit of 7 October 2026): facts in link attributes are filled tag by tag and a text fact
   cannot start with a script scheme; one shared check pins every outgoing request to a public address (encoded and IDN
   hosts, IPv6, NAT64); imported settings are validated and content imported before 3.3.2 is checked again; sign-in gives
   one answer for locked, blocked and wrong, counts behind the proxy and per IPv6 /64, and sessions end after 8 hours idle
   or 24 hours; e-mail and passkey changes need the password; no third-party CAPTCHA on the reporting channel, reports in
   a flood are accepted and flagged; the right page password always opens the page.
8. 3.3.4 (security, after the audit of 8 October 2026): the Claude sign-in (OAuth) approves only the request the person
   saw; the consent screen leads with where the app returns, warns for hosts that are not Claude's, marks apps never
   approved and pre-selects drafts only for foreign hosts; an optional setting allows only Claude's own apps; a code or a
   refresh token is redeemed once (a 30-second retry of the same refresh gets the same pair, a later reuse revokes the
   app); unused registrations are removed after a day. Existing connections keep working.

## 3.2 – one admin, grouped by job (released 4 October 2026)

After a UI/UX and a product review; owner decisions of 4 October 2026. Idents, URLs, settings keys and MCP names stay.

1. **The menu by job:** Content · Company · Customers · Appearance · Claude · Site care · Administration. Hubs keep related
   screens behind one item with tabs: **Business details** (company and opening hours, facts, claims, blueprints – open to
   editors, the legal identifiers stay with administrators), **Claude settings** (connecting, instructions, guardrails,
   every connection; Ask Claude, scheduled runs, the notebook and the sessions as tabs), **Features** (with Add-ons).
   System status is its own screen; old Settings tab addresses redirect.
2. **Drafts-only Claude does more:** it saves hidden collection items, proposed opening-hours exceptions that a person
   applies, triage suggestions and notebook entries. Facts stay with full access.
3. **Waiting for you** on the dashboard: everything that waits for a person – drafts of pages and site parts, news drafts,
   hidden items, proposed hours, finished requests, comments on drafts, the draft look. `list_pending_review` and the
   prompt `review_pending` for Claude.
4. **Bookings and Whistleblowing are features**, off on new installs and kept on where they are used; Statistics has one
   switch (the feature).
5. **Clearer names:** Ask Claude, Integrations (with cards for webhooks, the mailing service and analytics), Features,
   Blueprints, Writing assistant (your own key); "Claude never runs on the site". Calmer Integrations and Import and
   export screens; First steps suggest a blueprint.
6. 3.2.1 (found while retaking the screenshots): dates in words in the English and German admin no longer show Czech
   month names; hidden steps of multi-step forms and the booking element's fallback field stay hidden, and radio buttons no
   longer stretch to the full width; "Select parent element" and Esc in the builder select the parent again (broken since
   1.4); the last messages that still said "Extensions" or "AI assistant" say Features and Writing assistant.
7. 3.2.2: the booking calendar no longer stays on "Loading…" after a day is picked (the month and the free times shared
   one request counter since 3.0); picking a day marks it without reloading the month, and a late answer for another day
   or service is dropped. A browser test books through the calendar.
8. 3.2.3 (owner decision of 4 October 2026): with Bookings switched off, the cancel page and the .ics file from the
   e-mails keep working, so people who booked can still cancel; new bookings and free times stay off.

## 3.1 – ask Claude from the dashboard (released 3 October 2026)

1. **Ask Claude:** a box on the dashboard whose text becomes a request for Claude (with attachments, the title from its
   first sentence), example requests that depend on the sections the person may open, the person's latest requests, and
   whether a scheduled run picks requests up. "Copy for the Claude app" copies the text with the site's address.
2. Not a chat inside the admin: the site still never runs Claude and holds no Anthropic key (decided on 3 October 2026).
3. 3.1.1 (after a UI/UX and a product review): the requests and scheduled-run prompts match what a drafts-only connection
   may call – what it may not save goes into the note as a proposal, checked by a test; Ask Claude knows whether Claude is
   connected and stays out of the demo, "Connect Claude" is the first step; the Client and Enquiries only presets can ask
   Claude; Whistleblowing only for its readers; confirmations name the action and are red when dangerous; own icons for
   seven sections; the sidebar keeps the current section in view; a skip link; the Scheduled runs page no longer
   overflows; German dates, "Fakta", "Menü"; Czech texts left in the English admin translated.

## 3.0 – opening up (released 3 October 2026)

1. **Add-ons and the extension API:** code from other developers in `extensions/<slug>/`, hooked in through a versioned
   API (events, filters, tokens, admin pages, tools for Claude, jobs, settings), switched on by an administrator who trusts
   it, switched off by itself when it fails. A recorded contract that holds through 3.x (docs/EXTENSIONS.md).
2. **Online booking of appointments:** services, people with their hours and days off, free times that respect breaks,
   buffers, lead time and daylight saving, no double booking, confirmations, cancel links, reminders; no payments.
3. **Structured importers:** a common base with a preview, a mapping and a batch runner; Ghost, Blogger, Joomla, Drupal and
   Webflow next to the WordPress importer.

## 2.17 – the rest of Claude as the site's operator (released 3 October 2026)

1. **Undo a whole Claude session:** every content row a session changes is kept before and after; Change log → Claude
   sessions takes it back in one step, leaving rows people changed since unless told otherwise.
2. **Scheduled runs:** the site keeps schedules (review, report, triage, requests, custom), a Claude routine asks what is
   due and reports back, drafts only; missed runs raise an alert.
3. **The admin on phones:** tabs on one scrolling row, one header row, the menu as a sheet.

## 2.16 – shared across your sites (released 3 October 2026)

1. **Shared design kit:** the fleet console publishes versions of its design system, classes, components and saved
   sections; member sites that opt in receive each version as a draft look, component drafts and library sections –
   never published by themselves, signed and verified, without custom code.
2. Shared blocks are covered by the same kit: a component kept on the console arrives on the sites as a draft.

## 2.15 – Claude as the site's operator (released 3 October 2026)

1. **Requests for Claude:** staff write requests with attachments in the admin; Claude does them as drafts and answers
   with notes and links; the requester gets an e-mail when it is done.
2. **Comments on drafts:** a shared preview can take comments on elements – no account, the link is the permission.
3. **Every change says why:** write tools take a reason, kept in the change log.
4. **Guardrails for Claude:** an hourly change limit, protected pages, no deleting – for every connection.
5. **Agent notebook:** decisions, wording rules, credits and history, read and written in the admin and over MCP.
6. Moved to a later release: undoing a whole agent session and scheduled agent runs.

## 2.14 – clean and compliant without effort (released 3 October 2026)

1. **Links that look after themselves:** a changed address rewrites the site's own links; 404s get a suggested target
   and, opt-in, a redirect by themselves; orphan pages and broken links across the site, for Claude to fix as drafts.
2. **Content hygiene:** media clean-up (unused, duplicate, oversized; alt texts in bulk), a content check in the editor,
   a translation overview and bulk editing in lists.
3. **EU duties as templates:** a cookie scanner with a `{{cookie_table}}`, anonymising enquiries instead of deleting
   them, a record of processing, an accessibility statement from the audit and an accessibility toolbar for visitors.
4. **Personal data requests:** find, export or erase everything about one e-mail address.
5. **Whistleblowing channel:** encrypted reports with a case number and a code, follow-up, appointed readers and the
   legal deadlines – never over MCP.
6. **Password-protected pages** – never cached, indexed or searchable.

## 2.13 – connected to Google and the CRM (released 3 October 2026)

1. **Connections:** a curated list of outside services (Google, Bing Webmaster Tools, HubSpot, Pipedrive, Raynet) with
   encrypted credentials, OAuth with PKCE, a rate limit, a delivery queue with retries and a log without content.
2. **Google Business Profile:** the opening hours and their exceptions go out, news can become posts, reviews and the
   rating come back – with a Google reviews element and two facts.
3. **Search data in Statistics:** Search Console and Bing queries, pages and sitemap counts, daily, also for Claude and
   in the monthly report.
4. **Enquiries to a Google Sheet and to the CRM** (HubSpot, Pipedrive, Raynet), per form, job applications only on request.
5. **Social post drafts** for every published news item – edited, copied and posted by a person, never by the site.

## 2.12 – leads and forms (released 3 October 2026)

1. **Multi-step forms and quote calculators:** steps, fields shown by another answer, and a price estimate the visitor
   sees live and the server computes again.
2. **Enquiry triage:** a kind, a priority and a drafted reply for every enquiry – by a rule, by Claude or, when switched
   on, by the AI assistant; a person's sorting wins and nothing is sent by itself.
3. **Forms that know where they are** (the service, product or page an enquiry came from) and **a thank-you with next
   steps** – when you reply, counted in your opening hours, and who.
4. **Calls, e-mail and WhatsApp clicks as leads**, per page and cookie-free.
5. **Testimonial requests with consent:** a personal link; the answer arrives as a hidden draft reference.
6. **New elements:** pricing table, before/after slider, hotspots, timeline.
7. **Automatic share images** from the title and the brand colours.

## 2.11 – content types that run themselves (released 2 October 2026)

1. **Ready-made collections:** a gallery of presets – team, branches, services, products, references, price list, events,
   FAQ, job openings, machines, courses, documents and an official notice board – each created in one click with its
   fields, item pages, structured data and a hidden page that lists it. New field types: date and time, file, location,
   choice, parameters and variants. The Collection list shows upcoming, current or past items by their dates.
2. **Events calendar:** a repeating event moves to its next date by itself, iCal for the whole calendar and each event,
   registration that closes when it is full or over, past events in an archive.
3. **Product catalogue without a checkout:** parameters to compare side by side, variants, datasheets and an enquiry
   basket the server checks against the products.
4. **Job openings that close themselves:** JobPosting with the closing date, an application form with a CV, applications
   deleted after a set number of months.
5. **Document library:** versions kept, a stable address of the latest file, download counts, expiry; a form can send a
   file by e-mail after the sign-up.
6. **Branches and a store locator:** LocalBusiness data for each branch, a list with search, the nearest branch and a map
   that loads only after a click.
7. **Official notice board:** posting and takedown dates, a permanent archive and an append-only audit trail.
8. **Screen mode** for a reception or showroom: news, upcoming events, today's hours, rotating on their own.
9. **Industry blueprints:** a package with the collections, facts, questions, audit checks and instructions for Claude a
   kind of business needs – clinic, manufacturer, craftsman, driving school, farm, municipality – applied in the admin or
   over MCP, and the current site exported as one.

## 2.10 – the site knows the business (released 2 October 2026)

1. **Business facts:** typed facts written once and used everywhere as `{{fact.key}}` – in pages, site parts, pop-ups,
   components, news, buttons and links; facts with a schema.org property join the organisation; llms.txt lists them.
   Computed facts (`{{years_since:2004}}`, `{{count:references}}`) never go stale.
2. **Claims inventory:** sentences that state numbers as plain text, and – after a fact changes – every sentence that still
   states the old value. The site audit flags unknown facts and proof numbers typed in by hand.
3. **Opening hours with exceptions:** holidays and shorter days, open now (`{{hours.status}}`), today's hours, a notice bar
   ahead of an exception, the exceptions in the structured data, and a printable door sign.
4. **People and links between collections:** a field that links an item to an item of another collection (a person to a
   branch, a reference to a service), a ready-made team collection, and the page of a person who left leads to the team
   page instead of a 404. E-mail signatures from people records.
5. **True until and review by** on pages, news, collection items and pop-ups: they hide themselves or ask for a review.
6. **Collection list filters** without reloading the page, with the names of linked items.
7. 2.10.1: tokens inside `<code>` and `<pre>` are examples and are never filled in (guides, documentation).
8. 2.10.2: no red “update source is not reachable” right after an update; a failed check is asked again after an hour.

## 2.9 – many sites as one (released 2 October 2026)

1. **Site keys:** every site has its own Ed25519 key pair, like the publisher's update signatures.
2. **Fleet console:** a Kaleta install with the extension "fleet" shows every paired site on one screen, the ones that
   need attention first, with a signed hourly report from each site and its own uptime check every 5 minutes.
3. **Staged updates:** test sites first, the rest after 48 hours without problems; security releases at once.
4. **The console cannot get into the sites** (decided on 2 October 2026): sites always call the console, never the other
   way round, and the console holds no token for any site. Claude reads the fleet on the console (`list_sites`,
   `get_site`) and changes a site through that site's own connection.
5. **Monthly report by e-mail** for each site's owner, with the agency's branding.
6. Fixed: automatic security updates now run; alert e-mails are in the site's language.

## 2.8 – a site that runs itself (released 2 October 2026)

1. **Background jobs:** one list of what the site does by itself, run by cron or by visits, one run at a time, with the
   last run, the last success and the error of each job in System status. The installer shows the cron line.
2. **Events:** one record of what happened (enquiries, publishing, backups, updates, failed mail and webhooks, 404
   spikes, failing jobs, blocks) – read by the alert e-mails and by Claude (`list_events`, `get_health`).
3. **Alert e-mails** for warnings and errors, at most one an hour.
4. **Updates that undo themselves:** after an update the site checks itself; a server error puts the previous files back.
5. **Firewall:** blocked addresses, networks and countries, a request limit, and a day's block for probing other systems.
6. **Domain and mail watch:** SPF, DMARC and DKIM with the record to add, certificate and domain expiry – daily.
7. **Security hygiene:** unused accounts and Claude connections, connections without an expiry; suspended by a setting.
8. **Speed:** real-user Core Web Vitals in Statistics without cookies, an audit of pages that got slower, preloaded
   custom fonts.

## 2.7 – move the sites (released 2 October 2026)

1. **Migration through two connections:** the `migrate_site` prompt – Claude reads the old site (for example through its
   Breakdance or WordPress connection) and rebuilds it here as drafts.
2. **Migration report:** every old address checked against the new site before the domain is switched – missing pages,
   pages not published yet, redirect chains, lost descriptions, forms and images – plus the checks before handing over.
   In Import and export and as `migration_report`.
3. **Old form entries** into Enquiries (`import_enquiries`).
4. **SEO plugin data** (SmartCrawl, Yoast, Rank Math) and **custom post types and fields** in the WordPress import.
5. **Builder:** a transparent header that turns solid on scroll, icons in menus, a mega menu with columns, more display
   conditions (language, URL parameter), copy and paste between sites, more scroll animations, motion while scrolling and
   hover effects.

## Direction after 2.6

Decided on 2 October 2026: the owner approved 102 items of a feature map – what business sites use on other platforms and
what Kaleta could become. They are ordered so that each release stands on the ones before: first moving sites (2.7),
then a site that runs itself (2.8), many sites as one (2.9), the business as data (2.10), content types that keep
themselves current (2.11), leads and forms (2.12), Google and CRM connections (2.13), upkeep and EU duties (2.14), Claude as
the site's operator (2.15), shared design and blocks across sites (2.16), and in 3.0 an extension API, appointment
booking and structured importers.

## 2.6 – try it, move in, measure (released 1 October 2026)

1. **Import from any site by its address:** the pages of a site on any platform (Wix, Webnode, Jimdo, Squarespace, Joomla,
   Drupal, WordPress without an export…) become builder pages with their images, and the old addresses redirect.
2. **A public demo** of the admin at demo.kaletacms.com, reset every hour.
3. **Google Tag Manager** in one field, with Consent Mode and ready-made conversion events for campaigns.
4. **An optional CAPTCHA** for forms: hCaptcha, Google reCAPTCHA v3 or Cloudflare Turnstile, on top of the built-in
   protection.
5. **Installed like WordPress:** upload the files, create a database, open install.php. The Docker image, the Coolify
   template, the command-line installer and the database from environment variables (2.1 – 2.5) are removed.

## 2.5 – easy to start (released 29 September 2026)

Kaleta does what it set out to do, but few people have tried it. 2.5 makes the first install short wherever it happens.

1. **The installer in German**, next to English and Czech.
2. **No database typing on platforms:** Docker, Coolify and similar platforms set the database (`KALETA_DB_*`); the
   installer asks only for the site and the administrator.
3. **Installation without the browser:** `php install.php` for scripts;
   the container installs itself on the first start when the address and the administrator's password are set.
4. **A Coolify template** (`docker/coolify.yaml`), tested in CI like `compose.yaml`.
5. **Straight to Claude:** the last installer screen shows the site's Claude address and a first prompt to try.

## 2.4 – for agencies (released 29 September 2026)

1. **The admin in German** – every screen and the builder; each user picks the language in My account. Polish and
   French follow once there is demand.
2. **Handing a site to a client:** ready-made roles (Client, Writer, Enquiries only), the agency's name, contact and logo
   on the sign-in screen and at the foot of the admin, and a **Before handing over** check in the site audit (also for
   Claude: `site_audit`, `kind: handover`).
3. **A guide link on every screen:** each part of the admin and the builder opens its article in the guide on
   kaletacms.com, in the admin language.
4. Moved to Later: visitor dictionaries keyed by English text – an internal change with no visible effect, better done
   on its own than next to a new admin language.
- 2.4.1: the guide gains Media, Statistics, Privacy and cookies, and Sending e-mail, and those screens link to them;
  SMTP errors in the admin language, clearer hints for the agency logo, bulk delete in Media and Google Analytics.

## 2.3 – leads (released 29 September 2026)

1. **Where leads came from:** the first page of the visit, its campaign and the referring site go with every enquiry and
   newsletter sign-up – remembered for the browser tab only, with the visitor's consent to marketing (a setting, off by
   default).
2. **Statistics that answer "what brings enquiries":** pages, campaigns, first pages and sites with leads and conversion
   rates, devices and campaigns of visits, pop-up conversions – the same report for Claude (`get_stats`).
3. **Forms:** several ticked options, a hidden value. A webhook per form was left out: form fields are edited by editors,
   and webhook addresses stay with administrators; the site webhook sends the form's id for routing.
4. **Embed element** for Calendly, Google Calendar and Forms, Microsoft Forms, Tally, Typeform, Airtable, Spotify and
   SoundCloud, loaded after a click; **code in the head of one page** for administrators.
5. **Accessibility in the site audit** (European Accessibility Act): contrast, link texts, alt texts, tables, frames and
   the accessibility statement; the cookie bar respects **Global Privacy Control**.

## 2.2 – Claude, in charge and safe (released 29 September 2026)

1. **What a connection may do:** everything the user may, drafts only, or read only – chosen on the consent screen and
   for personal tokens, never beyond the user's role. Existing connections keep full access. A connection limited to
   drafts or reading sees only the tools it may use, and publishing through it is refused before anything is saved.
2. **The change log tells a person's change from Claude's** and names the connection; Claude reads it with `list_changes`.
3. **Claude on by default** for new installations, "Connect Claude" in First steps, OAuth for sites in a subfolder
   (`/.well-known/openid-configuration` under the site).
4. **Instructions for Claude** from the site owner, given to every connection, and MCP resources and prompts (build a
   page, audit and fix, translate a page, write news, weekly review).
5. **Settings over MCP:** extensions, language versions, the cookie bar, SEO switches, analytics codes and head code.
6. The MCP protocol version is negotiated (2025-06-18, 2025-03-26, 2024-11-05).

## 2.1 – dependable (released 29 September 2026)

1. **Release and support policy** ([RELEASE-POLICY.md](RELEASE-POLICY.md)): monthly minor releases, one-step updates from
   any version, at least two minor releases and six months between deprecation and removal, removals only in a major.
2. **Recorded public contracts** (`tools/contracts`): MCP tools and parameters, design tokens and builder elements; the
   tests fail when any of them is removed or changed.
3. **English design token names** (`--ka-color-primary`, `--ka-space-m`…) next to the stored ones.
4. **Output budget in CI** (`tools/test-lighthouse.sh`): every starter site scores 99–100 in Lighthouse. Pages without
   their own description get one from their first longer paragraph; lazy images use `sizes="auto"`.
5. **MCP layer rebuilt** on one catalog (`Mcp\Catalog`) with one method per tool; PHPStan in CI.
6. **Docker image** (`ghcr.io/phprs-cms/kaleta`) and `compose.yaml`.
7. The daily check of the update channel and the project website runs again; documentation caught up.

## Direction after 2.0

Decided on 29 September 2026 after an evaluation of the product and the market: Kaleta does what it set out to do, but
nobody outside kaletacms.com uses it yet, and an MCP server alone no longer sets a CMS apart. The next releases earn trust
first, then make "Claude runs your site, safely" the product, then prove business value, then serve agencies. About one
minor release a month; the [release policy](RELEASE-POLICY.md) says what stays compatible.

## 2.0 – one clear system (released 29 September 2026)

Not new features – everything that exists is one English, builder-based system.

1. **Compatibility layers removed:** old class names, old admin URLs, old settings keys and old template helpers. The MCP
   `update_settings` keeps accepting old keys, so no connection breaks.
2. **One pop-up system:** per-page pop-up elements move to site pop-ups with a click trigger, then the element goes.
3. **The public REST API is removed** (deprecated in 1.8).
4. The hidden Czech MCP tool names stay – connections never break.

## 1.9 – findable: SEO and collections as landing pages (released 28 September 2026)

1. **Collection items as full pages:** SEO title, description, noindex, share image, versions and scheduled visibility.
2. **Site audit** in the admin and over MCP (`site_audit`): broken links across pages, builds, the menu and items, missing
   descriptions, duplicate titles, hidden pages in the menu, alt texts, the most frequent 404s.
3. Structured data per collection: Service, Person, Product/Offer, Event or FAQ.
4. The privacy policy template is generated from the enabled features – still a template with a disclaimer.
5. **Deprecation report in Health:** old class names, settings keys or helpers in custom code, pages using the old
   per-page pop-up element – a full release to react before 2.0.

## 1.8 – own and move your site (released 28 September 2026)

1. **Import of a Kaleta export:** “Start from an export” in the installer and Transfer → Import on an empty site; builds
   go through the same sanitising as any build, users and secrets are never carried. It serves host moves and agency
   starter kits at once.
2. **Backups include media:** an incremental media copy to the same FTPS or S3 target, a daily database backup when
   content changed, and one restore guide for both.
3. Page export carries its classes and components.
4. Signed webhooks (HMAC header) and a delivery log with retries.
5. The public REST API is marked deprecated: MCP is the way to integrate, webhooks carry events out, and the site export
   is the way out.

## 1.7 – safe redesigns (released 28 September 2026)

1. The design system, shared classes, components, the menu and header or footer variants get a **draft**, with publish,
   discard and the last 20 versions, like page builds.
2. **One signed preview of the whole site** with the draft look and all page drafts.
3. MCP look tools write to the draft by default; `publish_look` and `discard_look`. Site appearance in the admin gets the
   same Publish button.
4. The change log shows look changes before and after; the previous look is restored with one click.
5. **Ready-made templates of site parts:** four headers, four footers and plain or extended wrappers – structure only,
   the look comes from the design system; they go into the part's draft (admin and `apply_part_template`).

## 1.6 – Claude can do most of what the admin does (released 28 September 2026)

1. **Delete and restore over MCP:** news, collection items, collections, categories, pop-ups, components, saved
   sections and media; restore a page, news item or collection item from the trash; mark an enquiry handled or delete it.
   Collection items get a trash like pages. Destructive tools run only on an explicit request.
2. **Components and saved sections:** `list_components`, `save_component`; sections saved by people in the admin show
   up in `builder_schema` and `insert_section`. `update_category`.
3. **Enquiries stay available to Claude:** every read is written to the change log, and the /claude page, the FAQ, the
   guide and the privacy policy template say so.
4. **Context for Claude:** `site_info` returns the extensions, the languages (with their published state) and the cron
   state; every tool carries MCP annotations (read-only, destructive, idempotent), so clients know what to confirm.
5. **English build vocabulary over MCP:** build JSON keys and element types are English at the MCP boundary (`type`,
   `content`, `style`, `children`, `form`…). Input accepts both the English and the Czech form, output is English.
   Stored builds do not change.
6. **Parity guard:** `tools/test.sh` drives MCP by the English names, and a unit test fails when an admin write action
   has neither an MCP tool nor an explicit “admin only” entry (users, roles, keys, updates and backups stay admin only).
7. **Themeless:** custom PHP layouts are removed – no site uses one. Front templates are no longer overridable, the
   layout choice and `site_info.sablona` go away. Health warns about a custom layout folder that is still there.

## 1.5 – newsletter mailing (released 28 September 2026)

- **One newsletter template, styled by the design system** – colours, fonts, logo and corner radius come from the site's
  tokens; no e-mail builder. The newsletter has a subject, an intro text, the latest (or chosen) news items, a button and
  the company footer. One fixed renderer writes table-based HTML with inline styles and a plain-text part.
- Preview, test e-mail to yourself, send now or scheduled. Sending in batches through the mail queue, only through an
  SMTP relay set in Settings (Brevo, Amazon SES, Mailgun…); without a relay the feature stays off.
- Background jobs run on visits, so a low-traffic site would stall a send: sending is refused unless the cron (`/ulohy`)
  ran recently, and Health shows its last run.
- One-click unsubscribe (`List-Unsubscribe`, RFC 8058), no open tracking; a send log with the date and the count only.
- Claude: `draft_newsletter` and `send_test_newsletter`; the real send only on an explicit request and with the publish
  permission, like publishing.

## Direction after 1.4

Decided by the owner on 28 September 2026:

- **Claude over MCP is the main way to work with a site.** Most of what the admin does – create, edit and delete – has to
  work over MCP too. Enquiries stay readable over MCP.
- **Themeless:** the look of a site comes only from the design system, shared classes, components and site parts. No
  PHP themes and no custom layouts.
- **Newsletters follow the design system** instead of being built in the builder.
- **Safe redesigns:** site-wide look changes get drafts, like pages.

Order: first make the MCP path complete, then make look changes safe, then make the site portable, then make it
findable, then remove what is left of the old ways. Each step uses the previous one.

## 1.4 – English identifiers in the code base (1.4.0 and 1.4.1 released 28 September 2026)

The code moves from Czech names to English so contributors can read it. Nothing changes for sites: stored data, build
JSON, CSS hooks of the public site, public templates, MCP tools and old admin links keep working. Terms and the list of
what stays are in [docs/glossary.md](glossary.md).

Done in 1.4.0:

1. Preparation: the glossary, `tools/rename.php` (renames by PHP tokens, refuses name collisions; removed in 3.39), old class names as
   aliases, `tools/test-update.sh` (every change is tested as an update from the previous release) and a browser test.
2. Tools and tests.
3. PHP classes, functions, constants and variables (`Kaleta\Builder`, `Admin\Modules`…); release packages carry the
   previous release's class files for the update request.
4. Admin and installer templates, admin and site scripts (`tools/rename-js.mjs`).
5. Admin URLs `admin.php?module=pages&action=edit`, old URLs redirected, permissions migrated.

Done in 1.4.1:

6. Settings keys in English (migration 0026; old keys still accepted until 2.0).
7. UI source texts in English, Czech moved to a dictionary like the other languages; code comments in English.

Next, in 1.4.x:

8. Admin CSS classes and `data-*` attributes.

## 1.3 – pop-ups, newsletter services and a clearer Site appearance (released 26 September 2026)

### Pop-up builder

Today a pop-up is an element inside one page. 1.3 turns pop-ups into site-wide pieces built in the builder, like the
header and footer:

- **Types:** centred modal, slide-in from a corner, top or bottom bar, full screen.
- **Triggers:** after N seconds, after scrolling N %, exit intent, click on a link or button (`#popup-name`), inactivity,
  after N page views in a visit.
- **Where it shows:** all pages, selected pages, collection item pages or news, a language version, device
  (desktop / phone), date range, visitors coming from a campaign (`utm_*`) or a referring site.
- **How often:** once per visit, once per N days, until closed, never again after a form in it was sent – remembered
  in the visitor's browser, no cookies.
- **Library:** ready-made pop-ups – newsletter sign-up, lead magnet with a form, announcement bar, discount, event.
- **Accessibility:** focus kept inside, Esc closes, reduced motion respected, no pop-up covers the cookie bar.
- **Results:** views, closes and conversions (form sent) per pop-up, counted cookie-free like the site statistics.
- Claude can create and change pop-ups over MCP like other site parts.

### Site appearance, clearer

- One set of words everywhere: a **starter site** is content plus a style (chosen at installation), a **style** is a
  ready set of colours, fonts and corner radius, a **theme** is only the legacy custom PHP theme.
- Tabs instead of one long form: Style, Colours and readability, Fonts and sizes, Shapes, Dark mode, Brand, Import
  and export (W3C design tokens), with the live preview kept.
- No more styles are added on their own – a custom look is made in the design system or by Claude from the brand;
  a new style comes only together with a new starter site.

### Newsletter

Two steps: the first in 1.3, the second in 1.5.

1. **Subscribers sent to the mailing service the site already uses**. After the double opt-in the address goes to
   Brevo, MailerLite, Mailchimp, Ecomail or SmartEmailing (API key and list in the admin), or to any service through the
   existing webhook (Make, Zapier). Unsubscribing in Kaleta removes the address there too. Deliverability, bounces and
   spam rules stay with the specialist service.
2. **1.5 – a minimal built-in mailing for small lists** – “send the latest news to subscribers”, see 1.5 below.

## 1.2 – languages for the EU and beyond (released 25 September 2026)

- Around forty site languages; visitor texts translated into Czech, English, German, French, Spanish, Italian, Polish and
  Slovak, other languages fall back to English with dates in their own format.
- System addresses in the site language (`/news`, `/search`), old addresses redirect permanently.
- Site language chosen in the installer; imprint (Impressum) template and company fields.
- Language switcher and light / dark / device-based look with a switcher for visitors.
- Admin: distinct menu icons, chart tooltips, GitHub Sponsors link in the footer.
- 1.2.1: related content on item pages (a Collection list filtered by the shown item's field, without the item itself).
- 1.2.2: MCP accepts objects and arrays sent as JSON text (item values and builds were dropped or refused); breadcrumbs
  mark only the current page.
- 1.2.3: MCP reports unknown parameters and never resets the menu on unreadable items; Escape closes submenus.
- 1.2.4: tidy submenus and a centred mega menu panel; Escape works on every page with a submenu.
- 1.3.1: the mobile menu scrolls when it is taller than the screen; an automatic pop-up waits until the visitor closes the menu.
- 1.3.2: collections in several languages – a translated item keeps its address, a detail template per language, breadcrumbs to the translated section page; builder canvases without site pop-ups.
- 1.3.3: translating with Claude – a page translation starts as a copy of the original build, texts only for translation, the header and footer of a new language start as a copy.
- 1.3.4: a language is offered to visitors (switcher, hreflang, sitemap) only once its home page is published; MCP reads "true"/"false" sent as text correctly and reports collection item keys the collection does not have.
- 1.3.5: reading a site part over MCP creates nothing, the page list shows language addresses, and the template header loads the logo on language versions.
- 1.3.6 (security release): {{field}} values in Custom HTML are escaped, MCP tools check the user's sections, fixes from an admin review (admin language, news addresses, pop-up settings, spacing).
- 1.3.7: Language switcher element (for example in the footer), first visit in the browser's language, language filters in admin lists.
