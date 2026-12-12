# Changelog

## 0.95.0 (2026-12-12)

- «The week» of the channel can have a drawing on top: the one of every week (`cli/channel.php --weekly-image`), or one
  for a single week, which goes instead of it that week (`--week-image`, with `--week`), such as one for the holidays.
  On Telegram it goes in the same message, above the title, as the long text of the week does not fit under a photo
  (`imagetop` in a post and in a rich message). On WhatsApp, the post to publish by hand comes with the drawing and the
  text after it. `--image-ai` labels a drawing made with artificial intelligence. The drawings of the weeks that are over
  go when another one is set, and `--status` says which drawing the next one has.

## 0.93.0 (2026-12-06)

- A notice to some adults of the family records: `api::notify_adults()`, for children with no account (a nursery's
  day, whose adults the records give by the child's key) or for the adults a plugin chose. Each adult gets it by what
  stands for them and the notice would reach now; a number that stands for two of them, once. It goes with the adult as
  its item and `api::ADULTS` as its area, so `<plugin>_marandu_notice_done()` says what became of it for each adult and
  `notices_cancel()` takes it back. It returns the channels of each adult, empty for those it does not reach, to be told
  another way, such as by mail. `api::adults_reach()` says the same without sending.

## 0.92.1 (2026-12-06)

- «Your work» says the class of each line, as the dashboard block reads them since its contract 4: urgent (it cannot
  wait), attend (a person waits for an answer or a step: the conversations that are yours, unassigned or passed to you,
  a post that waits for its review, one that could not go out, what waits for the channel of WhatsApp) or review (to
  look at when there is a moment: that nobody gets the reviews, or that it is not known whether anyone waits). With an
  earlier block, what is not urgent is of today, as before.

## 0.92.0 (2026-12-06)

- Suggestions and «I don't understand something», with a security review: a person sends at most 10 proposals and
  doubts in an hour and 30 in a day (the sheet says so in words); the picture is read whole and drawn again, so that
  only a picture is kept (3 MB, 6,000 px a side and 16 million pixels at most); a proposal names a tool that is on the
  site. A vote on a help counts once a person and piece, only on a help they were shown; a page tells only of the notes
  it was given, each once in a session.

## 0.91.5 (2026-12-05)

- «I don't understand something»: when the rounded piece fills the window (a full-screen panel that does not scroll) or
  is taller than it, there is room for the balloon neither below nor above the piece; it stayed below, out of sight. Now
  it stays inside the window, over the piece, without its point.

## 0.91.4 (2026-12-05)

- A test of the page «Mail» or of the line (`--send-test`, `--test`) never has a copy apart, by whatever way it goes.
- Every mail says its language (Content-Language: what its HTML declares, else the one it was given, else that of the
  site): Gmail guessed it from a few lines, and offered to translate from English a short mail in Spanish.

## 0.91.3 (2026-12-05)

- The answers read from the mailbox of a tool, with their attachments, are declared to the privacy API, exported with
  the data of a person and deleted with it (matched to their account, or from its address); so are the copies of
  «Mail sent» and, of a proposal, what was answered and who passed it to Oksigenia.
- The suggestions and the warnings of the mail that does not go, when they fall to the administrators, leave out the
  accounts nobody reads: suspended, or that cannot log in (the account of the server, which the cron runs as).

## 0.91.2 (2026-12-05)

- «Mail sent», with the review of the screens: in dark mode the lines of the list and the chips are no longer underlined
  (the theme underlines every link of the main region); a mail that did not go because its person left these mails is
  not shown as a failure, in red, but as what it is.

## 0.91.1 (2026-12-05)

- The foot of the mails in the common look carries the postal address of the organization and a link to its page about
  the protection of the data, each on its line (`cli/mail.php --org-address=… --privacy-url=…`; both empty by default),
  after the lines the tool gives. The name of the centre at the foot only when the signature does not say it already,
  and in the plain text the unit under the name, without a dot between them.
- `api::mail_foot($lang)`: the address, the page and its words, for a mail a tool writes without the common look.

## 0.91.0 (2026-12-05)

- When the mail of the tools does not go, whoever receives the warnings of the limits (else the administrators) hears
  it by the mail of the site, which does not need the relay, and by Telegram if they joined it (the notice
  `mailstop`), once each time: when the oldest mail that fails has waited half an hour, when mails are given up (with how
  many) and when nothing waits failing and the mail goes again (`mail\relaywatch`). One of a send to many is given up
  after three days, not one.
- The attachments of an answer to a tool are kept with it (by BODY.PEEK, up to 25 MB an answer, 90 days):
  `api::mail_answer_files($component, $id)` gives them with their bytes, ready to pass on; `mail_answers()` keeps only
  their names.
- Every mail that does not arrive for good is told to its tool (`marandu_mail_event`, failed): also what came back
  refused for who sent it (DMARC, policy: `refused: …`, the address not noted) and what the line could not read.
- «Mail sent» keeps its copies encrypted with the key of the site, and shows the links of a mail as text: they are its
  reader's.
- A warning to whoever runs the site never has a copy apart.

## 0.90.1 (2026-12-05)

- The mails of a machine that nobody may answer (no-reply, do-not-reply and the like, the daemon of the mail, the
  postmaster) are not answers to a tool: neither kept nor told. The provider of a mailbox writes to it when it is set up
  or shared (Google's alerts of security), and a folder read later, such as the bin, may bring those.

## 0.90.0 (2026-12-05)

- «Mail sent» (`sent.php`), only for whoever runs the site: every mail of the tools in one place, with its day, tool,
  address, subject and what became of it (waiting, sent, delivered after a day without coming back, came back with what
  the other server said, or did not go). Found by a person, a family (by the name of an adult or of a child), an
  address or words of the subject, by tool, by what became of it and by days. Each one opens as it went: drawn in a
  frame where nothing runs, its text, its attachments.
- Each mail keeps its copy as it went, compressed, 90 days, with each picture and attachment kept once however many mails
  carry it; its line stays always. The daily task forgets the old copies. The Message-ID of each mail is kept.
- A tool that sends by itself notes its mails: `api::mail_log()` (with its pictures inside, `cid`, and its attachments)
  and `api::mail_log_status()` (by its id or its Message-ID: bounced, returned, refused or failed). A program outside
  the platform, by the line: `cli/mail.php --log=-`, one JSON object a line.
- A copy apart of every mail from the address of the organization (`cli/mail.php --copy-to=EMAIL`): a mail of its own,
  «Copy to <address>: <subject>», by the same way, its links without their address and without the way to leave, with
  a Message-ID that finds nothing; never of a mail from the address of a tool, nor of a test.

## 0.89.3 (2026-12-05)

- The name a person goes by, as Oksigenia Family says it; without it, the alternate name of an account only for a
  person of the staff (a role of teacher, non-editing teacher, manager or course creator): anybody else may have written
  anything in it. The piece of the suggestions says the same.

## 0.89.2 (2026-12-05)

- The mailbox of a tool may be read by a person too, who may archive or delete a mail before the pass: its folders change
  alone (`cli/mail.php --inbox=TOOL --inbox-folders=…`, without the password again; `inbox::set_folders()`), each folder
  it read goes on where it stopped, and a new one, such as all the mail of Gmail (`[Gmail]/Todos` in Spanish) or the
  bin, is read from the day of the mailbox without taking anything twice.
- What a mailbox sent itself is not even fetched (`NOT FROM` its own address in the search): Gmail keeps every letter
  sent by the relay in its sent mail and in all the mail.
- A report of a mail that already failed says nothing new: found again in another folder, it is not told to the tool a
  second time.

## 0.89.1 (2026-12-05)

- Each person is called by the name they go by wherever Marandu says their name alone: the greeting of the answers to a
  suggestion or a doubt («Hello, Raquel:»), who passed, approved, put up or saw something in the conversations, and the
  signature of whoever has none of their own. That name is the one of their family records with Oksigenia Family 0.3.48
  or later, else the alternate name of their account, else their first name (`local\names::call()`; the piece of the
  suggestions has its own, `proposals::call_name()`, so that it works in any plugin).
- The adults of a family in a conversation, with the name they go by and their surnames.

## 0.89.0 (2026-12-05)

- «Your work» says how many things wait (contract v3 of the block Tembiapo): each line of the doors of the conversations
  and of the channel has its `count`, and the shortcuts «Mine» and «Unassigned» theirs. A line about something another
  line counts already (one that has waited too long, one passed on that is also in «Mine») says 0, so that the bubble of
  the door does not count it twice.
- A door «Mail of the tools» for whoever runs the site, only while something waits for them: a mailbox of a tool that
  has not been read for half an hour (urgent, with what the server says), or mails that keep failing for half an hour.
  Its shortcut to the mailboxes is marked as new.
- What comes back by the relay with a mailbox full (5.2.2), or for the system or the mail itself (5.3.x, 5.6.x), no longer
  notes the address as bad: that mail failed, the tool hears «failed», and the address still receives.

## 0.88.2 (2026-12-05)

- An answer goes in the thread of the mail it answers: `inreplyto` in the options of `api::mail()` and
  `api::mail_letter()` (a Message-ID, without < >) puts In-Reply-To and References, by every way and from the line too.
  The answers a tool hears (`marandu_mail_in`, `api::mail_answers()`) bring their `messageid`.
- By the relay, a mail with its own `replyto` (a mail passed on, answered to the family) still has the mail to leave of
  its tool or of the organization in List-Unsubscribe, not that `replyto`.

## 0.88.1 (2026-12-05)

- The mailbox of what comes back of the mails from the address of the organization (`--inbox=local_oksigeniamarandu`)
  may be shared with other programs: there only the reports of mails of Marandu are taken, by their Message-ID, and
  nothing is kept as an answer. The Message-ID of a mail by the relay carries a mark of the site too, so that what comes
  back of another site that writes from the same address is not taken.
- A mailbox may be read in several folders (`--inbox-folders=INBOX,[Gmail]/Papelera,[Gmail]/Spam`), each from where it
  stopped, and each report once though it is in more than one. Each folder is opened with EXAMINE: the server changes
  nothing in it.
- A mailbox of the same account as the mail of the site enters with its password (`--inbox-site-password`), read each
  time and never kept by Marandu.
- With the relay chosen, the test of the page and of `cli/mail.php --test` no longer says it was sent by Mailjet, and
  `--status` no longer shows the lane of Microsoft, which the relay does not use.

## 0.88.0 (2026-12-05)

- A new way for the mails of the tools: the SMTP relay of the organization (its own mail service, such as the relay of
  Google Workspace). Once chosen (`cli/mail.php --relay-host=… --way=relay`, or on the page «Mail» once it is set),
  every mail goes by it: out, home and to Microsoft, and the tools with an address of their own, from it. Mailjet is
  not used then, and the notices of Moodle a tool marks go by the relay too.
- What waits in the line goes at a pace a minute (30 by default, `--relay-rate`) and up to a cap a day (9,000 by
  default, `--relay-cap`); a relay that takes nothing stops the pass, and the rest waits for the next minute. A mail to
  one person goes at once; if the relay fails then, a tool with its own address waits and tries again, and the rest
  goes by the mail of the site.
- What comes back goes to a mailbox that is read: that of the tool with its own address, or the one the site gives
  (`--relay-bounce`, read with `--inbox=local_oksigeniamarandu`). Each mail carries its id in its Message-ID. The reports
  of delivery that arrive there are not answers: an address that failed for good is noted, and its tool hears it as a
  bounce, as with Mailjet.
- Every mail by the relay brings the way out of one touch (List-Unsubscribe with the page and the mail, and
  List-Unsubscribe-Post).
- An event of Mailjet, or a report of the relay, that refuses the sender (DMARC, DKIM, SPF, a policy) does not mark the
  address: the mail failed, but the address receives as before.
- `api::mail_way()` says relay; `api::mail()` says relay for a mail that went by it.

## 0.87.3 (2026-12-04)

- A mailbox of a tool that cannot be read for half an hour is told, once, to whoever is told of the limits (the
  warnings of «Quiet hours and limits»), with what the server says; and once more when it is read again. Meanwhile the
  answers wait in the mailbox and are read as soon as it opens.
- The common look of the mails, as in its last version: a note stands out by a tinted ground with even corners, not by a
  rule on one side, and in the plain text its title goes on a line of its own; in the foot, the site goes under the
  name of the centre and each way to reach it on its own line, without middle dots.

## 0.87.2 (2026-12-04)

- The text of an answer read from the mailbox of a tool leaves out the signature too: it ends at the line that is
  «-- » alone, as mail clients write it. The full text keeps it. The answers already read are cut the same way.

## 0.87.1 (2026-12-04)

- `cli/mail.php --status` with a mailbox set left the line of the month empty: it said «Month: , waiting for the quota »
  instead of the mails of the month.

## 0.87.0 (2026-12-04)

- The answers to the mails of a tool with an address of its own: Marandu reads its mailbox by IMAP every five
  minutes, only reading (nothing is marked as read nor moved, so whoever reads that mailbox sees each answer as new
  still), with the client Moodle carries for its incoming mail. Each answer is kept once, matched to the last mail of
  that tool to that address, and told to the tool in `<plugin>_marandu_mail_in(array $mail)`: id, email, name, subject,
  text (without what it quotes), full, time, ref, userid and mailid (of that mail), files (the names of the
  attachments) and auto (a machine wrote it, such as an answer of holidays). The first time it reads from the day it is
  given. `cli/mail.php --inbox=TOOL --inbox-host=HOST:PORT --inbox-user=USER --inbox-password-file=PATH|-
  --inbox-since=YYYY-MM-DD` (it opens the mailbox before keeping anything), `--inbox-off` and `--inbox-read`; the page
  «Mail» says how each mailbox goes.
- `api::mail_sender()`, `api::mail_way()` and `api::mail_answers()`.

## 0.86.0 (2026-12-04)

- A tool can write from an address of its own on the domain authenticated in Mailjet, such as kitchen@ for the meals:
  its mails, the answers to them and what becomes of them go apart from the rest. Each mail of that tool goes from that
  address and with that name, and its answers go there unless the mail says otherwise. It goes only by Mailjet, home
  and Microsoft too, and never by the mail of the site, which sends from another address: when Mailjet stops or fails
  for a while, it waits in the line and tries again. Set in the page «Mail» («The address of each tool») or with
  `cli/mail.php --sender=TOOL=EMAIL --sender-name=TEXT` (`TOOL=` takes it away); Mailjet has to have the address, or
  its whole domain, as an active sender, and the domain has to sign with DKIM.
- `cli/mail.php --tool=COMPONENT` with `--way-for`, `--send-test` or `--test`: as if that tool sent it, to try a letter
  from its address. `--status` says the address of each tool and how many mails wait in the line now.

## 0.85.0 (2026-12-03)

- `api::join_implied()`: a plugin joins a number for one item with the permission it has (a person who gave their
  number to be written to and has not said no), without waiting for a send to many. It joins as implied, without any
  welcome; `notify()` reaches it with what the line may write first to in a day and its quality, as a send to many, and
  `send_text()` once it writes. It says why not: invalid, optout, declined, nomarketing, nowhatsapp or off.
- A number joined by permission that Meta says has no WhatsApp (131026, such as a landline) is no longer joined, its
  plugins hear it by `marandu_optout` with `nowhatsapp` as where it was said, and it is not joined by permission again
  until it joins by itself or writes. Whoever joined by themselves stays as they are.

## 0.84.1 (2026-12-03)

- «The week» can end with a footer line after the menu, such as the article of the month: in the agenda file, a line
  `---` and the footer below it; `--- whatsapp` puts it only in the text for the channel of WhatsApp.

## 0.84.0 (2026-12-02)

- «The week» of the channel of Telegram: one message a week for a site that wants its channel for information only. It
  goes on the eve of the first day with class of the week, at 18:00 (`weeklyhour`): on Sunday, or on the last day of a
  long weekend, as the calendar says; a week without class has none. It brings the agenda of the week, the one written
  for it (`cli/channel.php --agenda-file`) or the events of the calendar from its first day with class, and then each
  post of the kinds the site puts in it (`--weekly-parts`), with its heading, as text. Those posts do not go by
  themselves: they wait as `part` and are `merged` once it is out; `api::channel_state()` and `api::channel_stats()` say
  `ready` and `published` for them. Urgent posts still go by themselves, and «This week» of the calendar is not
  prepared while it is on.
- Rich messages and the posts of the channel take `sections`, each with its title, lines and text: in Telegram, a
  heading and its list; in the text of the channel of WhatsApp, a title in bold.
- `cli/channel.php`: what each kind of post does (`--kinds`), «The week» and its agenda, and `--status` with the next one
  as it would go.

## 0.83.3 (2026-12-02)

- The menu of an area outside the platform takes a `welcome`: what a chat reads when it joins by a code of that area,
  instead of the welcome of the site, which speaks of every notice of the organisation. A chat joined by a code of an
  area only ever got that area's notices; now its welcome says so too.

## 0.83.2 (2026-12-02)

- Each vote chooses whether it gives its result as soon as everybody with a ballot voted (ticked unless changed) or waits
  for its closing time; `votes::open(..., $early)`. The open votes say which: «Closes on …, or earlier if everybody
  votes». Those opened before keep closing early.

## 0.83.1 (2026-12-02)

- Once a vote closed, the link of each ballot shows its totals (each option with its votes and its bar, how many voted
  and when it closed) instead of saying that it no longer works; in the minute between its time and the task that
  closes it, that the result is on its way. To that end the hashes of the links stay after closing, without anybody
  next to them; the ballots still go.

## 0.83.0 (2026-12-02)

- Anonymous votes of small groups by WhatsApp: a board, a council, a staff meeting. A new page, «Votes», for whoever
  sets up the groups (the capability `local/oksigeniamarandu:votes`) and for the people marked to open the votes of
  their group: a group has people with a name and a mobile, with an account of the site or without one. A vote has a
  question, its options (for, against and abstain unless changed) and when it closes. Opening it sends each person a
  ballot by WhatsApp with a link of their own that votes once, from the mobile, without signing in. The page shows how
  many voted, who got no ballot (with a button to send it) and closes the vote now; it closes on its own when its time
  is up or everybody voted, and the result goes to the whole group by WhatsApp.
- Nobody can tell what anybody voted, not even with the database in hand: the key of each link travels only in the
  message, after the # of the address (the browser never sends it to the web server, so it stays out of its logs); the
  site keeps one hash of it next to whom it went, and the ballot another hash, which the first cannot give, with the
  option and nothing else; who voted is not written anywhere (the participation is the number of ballots), and on
  closing only the totals stay.
- The ballots and results can go out from another number of the same WhatsApp account: `cli/vote.php --phone=ID`. The
  two templates (`vote_invite` and `vote_outcome` unless named otherwise) go to Meta with
  `cli/vote.php --create-templates`, in the language of the site.

## 0.82.0 (2026-11-30)

- What a person of the team answers in a conversation reaches the plugins that listen, the same way as what the contact
  writes: `<plugin>_marandu_chat_out(string $phone, string $text, int $time, string $url, int $messageid, int $userid,
  string $template): void` in their lib.php, once for each new message the index sees. Written from Moodle (the user who
  wrote it), in Chatwoot (the user with the email of that person of the account, or 0) or from the app of WhatsApp
  Business of the number (0); the text without the signature on top, or the names of the files when it has no words; the
  template, the name of the approved message sent once the 24 hours were over, or empty. Not the notes, what a bot or
  Chatwoot writes on its own, what was brought in from a phone or what is older than a day. A function with fewer
  arguments gets the first ones. `cli/chat.php --chat-out-since=DAY [--chat-out-plugin=NAME]` tells again what was
  answered since a day.

## 0.81.1 (2026-11-30)

- The conversations screen without greetings: the start says the day («Viernes 20 de noviembre») instead of «Hola,
  Lucía», and the card of who wrote out of hours goes without «Buenos días». The open conversation of a list is told by
  its background alone, without the bar on its side (screen readers still hear it is the current one).

## 0.81.0 (2026-11-30)

- No tells of a made-by-AI look on any screen: no middle dots between data (a comma, a colon or brackets, as the
  sentence asks), no small labels in spaced capitals, no thick stripe of colour on one side of a box (a thin border all
  around, or none where its background already tells it apart) and the sheet of the 24 hours fades in instead of rising.
  The signature of someone without their own is «Luis (Recibos)»; the messages sent before keep theirs and are read as
  always. The lines of the marks of a contact already kept are rewritten on update. The seal of the wizard keeps its
  capitals: it is a rubber stamp.

## 0.80.7 (2026-11-30)

- «Sugerencias» and «No entiendo algo» without the last two tells of a made-by-AI look in their code: the help of a
  tool, the card of something that does not work and the card of a doubt have a thin border all around instead of a
  coloured stripe on one side, and the browser of something that does not work goes with commas (the ones saved
  before, with middle dots, are still read).

## 0.80.6 (2026-11-30)

- «No entiendo algo»: a pinned note next to the right edge of a phone made the page wider. The area a finger can touch
  around it, 11 px more each way, went past the edge, and the browser shrank the whole page. Now a note stays 40 px
  inside the page, also at the bottom, and still at the corner of its piece.

## 0.80.5 (2026-11-29)

- Every JavaScript file, style sheet and template has the whole licence header of Moodle, with `@copyright` and
  `@license`, as the plugins directory asks. Also the files of «Sugerencias» that other plugins copy.

## 0.80.4 (2026-11-29)

- The update removes the rows of `chatui:You` that a checkout of «Language customisation» kept from an earlier
  version: that page never removes rows, and the old one still clashed with `chatui:you` on MySQL.

## 0.80.3 (2026-11-29)

- Two strings of the chat had the same name but for a capital letter (`chatui:You` and `chatui:you`). The unique key of
  the language customisation in MySQL does not tell them apart, so «Language customisation» stopped with «Duplicate
  entry» on any site with MySQL. The one with the capital letter is now `chatui:youcap`.

## 0.80.2 (2026-11-29)

- The code of «Sugerencias» and «No entiendo algo» without a warning of the code checker, also when copied into a plugin
  with a longer name: lines of 132 characters at most, no backtick in a string and no comment that starts with a quote.

## 0.80.1 (2026-11-29)

- «No entiendo algo» and the marks of «Sugerencias» skip a title only for screen readers (sr-only, 1×1 px): inside a
  rounded form it won over the form, and the sheet named the hidden title and not the piece. A piece is now 4 px at
  least each way.

## 0.80.0 (2026-11-29)

- Scopes for «Sugerencias» and «No entiendo algo», for a site that several centres share: a tool says the part of
  the site of each page for each person (`<plugin>_oks_ambito()`) and who looks after it (`<plugin>_oks_personas()`),
  and its help gets the scope (`<plugin>_oks_ayudas($ambito)`). Notes and the help learnt from answers stay in their
  scope; doubts, failures and the summary of the day reach the people of their scope; each reader sees their scopes.
  Without these functions, everything belongs to the whole site, as before.
- The lines of the suggestions and the notes without middle dots: «Preguntó Ana. Respondió Carmen», «Luis Medina, hoy
  a las 10:42, en Oksigenia Meals».

## 0.79.1 (2026-11-29)

- «No entiendo algo» and the marks of «Sugerencias» no longer pick what nobody sees: the content of a closed
  `<details>` keeps a box in Chrome (`content-visibility: hidden`), and a rounding over the empty place where a closed
  menu would open said «Has rodeado» and the name in that menu. Also a piece with `visibility: hidden`.
- On a phone, the ring of what was rounded goes under the sheet, not over its text, and the page moves up so that the
  piece shows above the sheet.

## 0.79.0 (2026-11-29)

- The menu of an area outside the platform can be a photo, uploaded once per bot; an answer changes the text below it
  while it fits in 1,024 characters.

## 0.78.0 (2026-11-28)

- The menu of an area outside the platform on Telegram: its command in the chat of whoever is in the area, presses to
  a tray the program collects (`cli/outside.php --inbox`), answers in that chat alone (`--reply`), and a no to the
  notices of one area (`--optout`).

## 0.77.3 (2026-11-28)

- With no people chosen for a tool, its suggestions, failures and doubts go to the people of Marandu or, without them,
  to the administrators. The picture of a page draws the SVG made with `<use>`, of the page or of a file of the site.

## 0.77.2 (2026-11-28)

- «No entiendo algo» after its review: the sheet says that doubts go without a picture; whoever did not ask does not
  see who did («Nota del centro · respondió…»); the answer is one choice of three (only to whoever asked, pinned for
  everyone, and as its help), with its seal and «Deshacer» while nobody has heard it; the bar of the rounding says its
  mode, with «Salir» as an outline and without «Esc» on touch screens, over the whole header; what was rounded is
  ringed on the page and the balloon points at it; a single note has no number, the notes have a folded corner, a
  touch zone of 44 px and their first line on hover; «Ocultar notas» on the right, beside the help of the page; a note
  opened from a notice of the same page; plain words in the texts.

## 0.77.1 (2026-11-28)

- The card of the doubts of a piece and its first question had the same id on the page «Dudas».

## 0.77.0 (2026-11-28)

- «No entiendo algo», the third way of «Sugerencias»: the person rounds on the page itself what they do not understand
  and gets first the help that piece has (the tool's, declared in `<plugin>_oks_ayudas()`, or an answer that became
  it), with «Me vale» and «No me aclara, pregunto»; if they ask, the doubt goes without a picture (the piece, the
  question, the version). Whoever looks after the tools reads the doubts together by piece in the tab «Dudas», answers
  them and chooses whether the answer stays on the piece for everyone and whether it becomes its help; the person who
  asked hears it, and the notice opens it on its piece. With the sheet, they pin notes of the centre too. The notes show
  as small yellow squares at a corner of their pieces, which can be hidden; those whose piece left its screen go to
  «Notas sin sitio», to be put somewhere else or removed. Tables `note` and `help`, fields `piece` and `noteid` of the
  suggestions, service `local_oksigeniamarandu_notes`. In Spanish, English and Portuguese.
- A box rounded inside its label says the words of the label, not «on».
- `api::outside()` and `cli/outside.php`: notices by Telegram from the organization's own programs, to the chats joined
  to one of their items (an area and a number), as the notice «outside» (only Telegram, its text with its lines), once
  per reference; the code and the link to join, how many joined, and letting them go. Answers always in JSON.
- A notice only for Telegram keeps the lines of its values.

## 0.76.1 (2026-11-28)

- The mould of the common mail copied again: a line break inside a paragraph, a small note or a note stays in the
  HTML («Un saludo,» and the name below), with a `<br>` that any mail program understands.

## 0.76.0 (2026-11-28)

- «Sugerencias» keeps what each mark rounds on the page, besides the picture: the piece with the common name
  (`data-oks-anchor="<screen>.<piece>"`, or what `anchorattr` says) if there is one, its words (its `aria-label` if it
  says them apart), its path and its tag; among the pieces that can be named, the one whose box falls most inside the mark, with a quarter at
  least. The card says it in a line («Marcó «Renovar»»), so that a suggestion about a piece is read without opening
  the picture and those about the same piece can be put together. It goes to the receiver of Oksigenia as `anclas`,
  from Moodle and from a page outside it.

## 0.75.2 (2026-11-28)

- «Sugerencias» in Portuguese of Portugal and of Brazil.
- The line and the tool of a suggestion are read in whatever language the AI labelled them («Resumo:», «Ferramenta:»):
  before, only in Spanish or English, and a prompt translated with its labels left the suggestion without them.

## 0.75.1 (2026-11-28)

- By the mail of the site, the mails can go from an address that exists and answers (`mailsitefrom`;
  `cli/mail.php --site-from`), with the answers there too: a no-reply weighs against them at Microsoft. With an SMTP
  that signs in, it has to be an address that account may send as.
- The headers that ask Mailjet not to track go only when the site sends by the SMTP of Mailjet.
- `--test-file`, `--test-subject` and `--test-reason`: a test with a letter of the organization's own, by Mailjet
  (`--test`) or by the way of the address (`--send-test`), to measure where a real letter lands.

## 0.75.0 (2026-11-28)

- The mails to Microsoft (Hotmail, Outlook, Live, MSN; the domains, a setting) can go by the mail of the site while the
  domain of Mailjet makes its name there (`mailmsway`): the first ones of the day still by Mailjet, to warm it up
  (`mailmswarm`, 10; 0 for none), and up to a cap of the day by the site (`mailsitecap`, 1500), past which by Mailjet
  again. By the mail of the site, a mail out of home brings the way out of one touch too. The page «Mail» has its card,
  with the month by way; `cli/mail.php --ms-way --ms-domains --ms-warm --site-cap`, `--way-for` (where a mail would
  go, without sending it) and `--send-test` (a test by that way).
- A site that installed 0.70.0 had the plugin of a mail required: it is optional, as it should.

## 0.74.3 (2026-11-28)

- The piece of the suggestions travels: the button and what loads the sheet live in the class (`proposals::button()`,
  `assets()`, `js()`; the API keeps its functions), the notice by Telegram goes only if the plugin declares it, and the
  sheet loads once on a page even if two plugins bring their copy. kit/proponer of hq copies it into any plugin.

## 0.74.2 (2026-11-28)

- The answer by mail to a suggestion, after its review: «Not this time» goes without a button; the signature says the
  role, «Coordinates the improvements»; «Done» names the screen where it was proposed, as the person knows it, and its
  button is «Open the page» (the version stays in the title); the caption of the picture says «with what you marked»
  only when it carries marks (the sheet sends how many).
- The class of the suggestions works without Marandu: its notices by Telegram and the mail in the common look, only when
  Marandu is on the site. It goes copied into other plugins (kit/proponer of hq).

## 0.74.1 (2026-11-28)

- «Sugerencias», after its review: nothing painted over the logo in the picture (what the page says without JavaScript,
  and the texts for screen readers, out of the copy); white letters on the send button, also at night; the ways out of
  a card take its whole width; the groups carry their icon again; «why not» is a box that grows, where Enter saves and
  Shift+Enter breaks the line; the square of the icon of the sheet, seen on any paper.
- In the answer by mail, the picture of a phone goes narrower; the notices of the suggestions carry the icon of Marandu.
- The sheet takes its texts, the addresses of its files and where it sends from window.ProponerConfig too (or a JSON
  with id «proponer»): an external function of another plugin, a function, or a receiver outside Moodle.

## 0.74.0 (2026-11-28)

- «Sugerencias», the piece of every tool for ideas and for what does not work (it was «Propose an improvement»):
  - the button, a pill with its icon and its word in the header, the icon alone on a phone;
  - the sheet: the page taken as it was goes onto a desk and is marked there, at the size it fits, and the sheet asks
    first «Tengo una idea» or «Algo no funciona»; an idea is marked with a highlighter, what does not work with a red
    pen; what does not work goes with the version of the tool, the browser in words and the screen; on a phone,
    marking takes the screen and writing goes in a sheet from below;
  - what does not work reaches the people who receive them at once (Telegram and the bell); the ideas, in a summary of
    the day from 8:00;
  - the page of whoever receives them: three tabs (to attend, at Oksigenia, closed), what does not work first, each
    card with its picture and three ways out saved as they are made: done in a version (written, and editable), not
    and why (one line, Enter), or to Oksigenia; «Undo» while the person has not heard it;
  - whoever proposed it hears how it ended, ten seconds later, in the bell and by mail in the common look, with what
    they proposed and their picture;
  - «Pass to Oksigenia» sends it to the receiver of Oksigenia (`proposalreceiver`, aravo.oksigenia.com by default),
    without the name or the mail of the person; the site asks it once a day and passes its answer on.

## 0.73.0 (2026-11-28)

- The way out of the mails that can be done without, with one touch (RFC 8058): `baja.php` with a signed token (the
  address, the tool and the kind of mail). The POST «List-Unsubscribe=One-Click» of the mail program leaves at once;
  opening the address shows what it stops, with a button, and lets the person come back; opening it never changes
  anything. What cannot be done without keeps coming.
- `api::mail()` takes `category` (the kind of mail) and `essential` (true unless the plugin says false): a mail that can
  be done without does not go to an address that left its kind, or every kind of its tool, and says `optedout`, now or
  when it leaves the line. `api::mail_optout_url()`, `api::mail_optout_state()` and `api::mail_optout()`; the plugin hears
  each change in `<plugin>_marandu_mail_optout()` and names its kinds for the page in
  `<plugin>_marandu_mail_category_name()`.
- By Mailjet, a mail without a way out of its own brings ours: the page with its one click and a mail to the address
  that answers. Mailjet keeps it, and puts its own only on a mail whose way out is just a mail address.

## 0.72.1 (2026-11-28)

- The mould of the common mail copied again: the hidden line (what a mail program shows before opening it) ends in 3
  invisible fillers, not 20; with 20, an invitation fell in the junk of Outlook.

## 0.72.0 (2026-11-28)

- A mail by Mailjet without a way out of its own brings ours: `List-Unsubscribe` with a mail to the address that
  answers it (its reply-to, or the sender of Mailjet), with «Unsubscribe» as subject, and no one-click. Mailjet puts its
  own way out on every mail that does not bring one, and whoever takes it may be stopped for every mail of the account;
  this way it reaches a person. A send to many with its own way out keeps it; the mail of the site does not change.

## 0.71.3 (2026-11-28)

- The common mail has a `code` piece, a code to type by hand (`['code' => '482913']`): large, with air between the
  figures and in its box, and alone on its line in the text version. The logo of the mail is marked `om-logo`.

## 0.71.2 (2026-11-27)

- The template of the common mail, copied again from its mould: no stray blank line after each piece of the text
  version, and `pictureframe` in a picture piece, a thin edge in the colour of the lines (also in dark) for a picture as
  white as the paper, such as a whiteboard.

## 0.71.1 (2026-11-27)

- The text version of the common mail has never more than one blank line in a row (there were three around a picture
  and before the button).

## 0.71.0 (2026-11-27)

- Attachments in `api::mail()` (and `api::mail_letter()`): `files`, each with name, mime and data, by both ways and also
  in the line. 9 MB at most for all the attachments of a mail (Mailjet takes 15 MB a message, and an attachment grows a
  third in base64): past that, the mail does not go, `api::mail()` says `toobig` and the plugin hears it.
- The common mail: a link whose words are its own address is written once in the text version.
- A notice with its mail (`api::mail_notice()`) goes with the text version kept with it, not one made again from the
  HTML: the text was kept under another name than the one it was looked for by.
- A name of the organisation with «&» is written once, in the mails and on the cards.

## 0.70.2 (2026-11-27)

- Every date of the page «Mail» in the same way: «today at 15:58», «yesterday at 16:08», «on 24 November at 16:08».
- The templates of the common mail are `letter/mail.html.mst` and `letter/mail.txt.mst`: the checks of Moodle take any
  `.mustache` as the template of a page, also out of `templates/` (the tag v0.70.1 stopped there).

## 0.70.1 (2026-11-27)

- The templates of the common mail live in `letter/` and are rendered with the Mustache of Moodle, not as templates of
  pages: a mail keeps the attributes of tables that old mail programs read, which the checks of the templates of Moodle
  take as obsolete HTML (the tag v0.70.0 stopped there).
- The page «Mail», after its review: the domains of home as chips with their ×, and a field that adds one on Enter;
  the way out of home as one choice of two cards, Mailjet off with its reason until it is ready; each card its own form;
  the latest mails and the addresses that do not receive in words («It bounced: that address does not exist», «Mailjet
  did not answer and it went by the mail of the site»), with what the other side said in small; «Today, 15:30»; the
  names of the tools also when this site does not have them; the numbers with their separator of thousands; and «Propose
  an improvement» in the row of the links of the header, on every page of Marandu.
- The buttons of the mails name what they do: the notices of Marandu say «Decide on the send», «See the spend of the
  month» or «See your notices», and its warnings «Check Mailjet», «See the quota of the month» or «Check the
  connection»; a notice whose text is its title does not repeat it.
- The processor of mail of Moodle takes a notice sent by the way of Marandu as sent (tested on its own).

## 0.70.0 (2026-11-27)

- The mails of the tools of the site, by one way. To the addresses of home (the domains the site says; by default that
  of its no-reply address), by the mail of the site; to the rest, by the mail of the site too or by Mailjet, from a
  sender of the organisation on a domain signed with DKIM. Always with their pictures inside (`cid:`), a text version,
  `Auto-Submitted: auto-generated` and no tracking (no pixel, `TrackOpens` and `TrackClicks` disabled).
- `api::mail($to, $subject, $html, $text, $images, $options)`: to a user or an address. A mail to one person goes at
  once and, if Mailjet fails for a while or is stopped, by the mail of the site, so that it never waits. A send to many
  (`bulk`, with `unsubscribe` for `List-Unsubscribe` with one click; or `later`) waits in a line that goes out each
  minute, 50 mails a call, never by the mail of the site, and is tried again for a day. `routine` marks what is daily
  and repeated.
- The common look of the mails of the tools (templates `mail_letter` and `mail_letter_text`): the band in the colour of
  the organisation with its logo on a white plate, the letter on white paper, and a foot with who writes, why it
  arrives and, to many, how to leave; light and dark for the programs that ask, the logo always readable when a program
  inverts the colours. `api::mail_html($pieces, $lang)` fills it from the site (the name, the colour and the logo of its
  cards) with the pieces of a plugin (heading, greeting, paragraphs with bold, data, a short list, a note, a picture,
  one button, a link, a small line, the signature, the foot, the way out), in the language of the reader;
  `api::mail_letter($to, $pieces, $options)` builds and sends at once.
- The notices of Moodle of any plugin (`message_send()`) go the same way, on Moodle 5.3 and later (hook
  `before_email_to_user`): `api::mail_notice($message)` before `message_send()` gives the notice its mail in the common
  look, which goes out with its pictures inside (home by the mail of the site, the rest by Mailjet when the site chose
  it) while the bell keeps what it had; `api::mail_from($component, $routine)` as sender sends the notice as it comes,
  by Mailjet out of home. If Marandu cannot send it, Moodle sends the notice as always; unmarked mails are never
  touched. Marandu's own notices (a number that joins an account, the spend, the channel of WhatsApp) and its warnings
  (a channel stopped, the cap of the month, Mailjet aside, the quota) already go this way, in the common look.
- Mailjet refuses the keys or the sender (401, 403): it stays aside 15 minutes at a time, whoever is told of the limits
  hears it once, a mail to one person goes by the mail of the site and a send to many waits.
- The quota of the month of the plan of Mailjet: what Mailjet counts for the whole account each hour (also what other
  tools send by it) or what Marandu sent, the more. Past a share (80 % by default), what is routine goes by the mail of
  the site; at the quota, a send to many waits for the next month or for a person who lets it go, and a mail to one
  person goes on. Warnings at that share and at the quota, once a month each.
- The events of Mailjet (`mailjet.php`, with the key of the site): a bounce for good, a block and a mark of spam are
  noted; an address that bounces or is blocked receives nothing more, one that marked spam nothing of a send to many nor
  routine. The plugin whose mail it was hears it in `<plugin>_marandu_mail_event($email, $event, $why, $ref, $time)`;
  a mail Marandu did not send goes to every plugin that listens. `api::mail_state()` says how an address is.
- The page «Mail» (also from the panel), without the look of a form: the domains of home and the way of the rest; the
  keys of Mailjet (kept encrypted, never shown), the sender and the address for answers; four lights of what Mailjet
  says (the keys, the sender or its domain, DKIM and SPF; Mailjet can be chosen with the first three green); a test by
  Mailjet; where Mailjet tells its events; the month against the quota; the latest mails; and the addresses that do
  not receive, each with «Receives again». `cli/mail.php` does the same from the command line, with the keys on the
  standard input.

## 0.69.2 (2026-11-27)

- The robots that follow a link to look at it (the reader of links of Meta, the previews of WhatsApp, Telegram and the
  like, search engines, scripts, a HEAD request) no longer count as a visit: not as the tap on the button of a notice
  (`timeclicked`), nor as a visit to a post of the channel, in Telegram or in WhatsApp. They still go on to the same page.
  Meta began to follow the button of each template a few seconds after it went out, and the tap was marked on families
  that had not tapped anything.
- `api::is_robot(?string $agent = null)`, for a plugin that counts the visits to the page a notice opens: those robots
  reach it too.

## 0.69.1 (2026-11-27)

- Past the 24 hours, the conversation keeps the height: at its foot, a band says since when the contact waits, with
  «Choose a message» and «Internal note». The approved messages open in a sheet over the conversation, under the last
  thing the contact wrote, and close with the cross, the veil or Escape; chosen one, only that one shows, with «Change
  the message». On a wide screen the composer takes at most half the height. A conversation only to be read keeps its
  folded line.
- The staff guide «Attend» (Spanish) shows it, over two pages.

## 0.69.0 (2026-11-27)

- What a contact writes in a conversation of the team reaches the plugins that listen, whether the number joined anything
  or not: `<plugin>_marandu_chat_in(string $phone, string $text, int $time, string $url, int $messageid): void` in their
  lib.php, once for each new text the index sees (by the webhook of Chatwoot or by the task of each minute), with the
  number as digits with the country code and the address of the conversation. Not what the team writes, notes, what was
  brought in from a phone, what is older than a day or a contact without a phone. A plugin that fails does not stop the
  chat. `cli/chat.php --chat-in-since=DAY [--chat-in-plugin=NAME]` tells again what came since a day, to bring a plugin
  what came before it listened; the plugin knows a repeated message by its id.
- What waits for the quiet hours goes on the minute they end, not up to a quarter of an hour after.
- Two sends of the same item each say what became of their own notice (`api::bulk_items()`): an earlier one took what a
  later one queued.

## 0.68.4 (2026-11-26)

- A send that goes at once (a sample, or one under the limit of approval) no longer asks its plugin whether each item
  still goes (`marandu_bulk_item`): the plugin gave the items just now and may not have kept the send yet, and a plugin
  that looks for it by its id said no. Only a send that waited for its approval asks.
- An item its plugin drops is not written to and its number is not joined by the permission of the plugin; it says so in
  `api::bulk_items()` (`skipped`, why `plugin`).

## 0.68.3 (2026-11-26)

- «Propose an improvement» draws what enters with an animation as it is seen, not in its first, faded frame: in the copy
  html2canvas draws, every animation jumps to its end, also where the page allows no style sheet.

## 0.68.2 (2026-11-26)

- «Propose an improvement» takes the picture of pages with switches drawn with `::before` or `::after` (html2canvas put
  them inside the field and failed reading them).

## 0.68.1 (2026-11-26)

- A «no» to the last message a number got, when it came from a send to many (such as «we cannot come» to an invitation),
  is an answer to that, not a «no» to the messages: its plugin hears it with `<plugin>_marandu_bulk_answer($bulkid,
  $itemid, 'no', $time)` and says what to answer. Only the first thing written after that message, within a week, from a
  number that joined or not. The words, in each language, with `api::bulk_nowords()`. Only the words of leaving stop the
  messages, as always.
- A sample of a send (`api::bulk_request(..., $sample = true)`, one item) goes at once, also in the quiet hours, to see it
  before the rest.

## 0.68.0 (2026-11-26)

- A send to many can also reach items nobody joined for, with the permission their plugin has (`api::bulk_phones()`): each
  item may carry `phone` (E.164) and `implied` (such as `example:invite`), and `bulk_quote(..., $phones)` counts them as paid
  WhatsApp, each number once. When the send goes, the number joins for the item as implied, with no welcome, unless it said
  no (to everything, to that plugin, to the question to join or to marketing).
- Its first «no» stops what those plugins send, which hear it by `marandu_optout`, with a short answer; any other message
  opens the 24 hours and makes it as anybody who joined. `api::item_channels()` says `implied` until then.
- `api::bulk_items()`: by item, whether it is queued, waiting (and why), sent, delivered, read, failed, without WhatsApp or
  skipped, by which channel and whether it went by the permission.
- Each hour the site reads from Meta the quality of its number and the people a day it may write first to
  (`whatsapp_business_manager_messaging_limit`). The queue writes first to 80 % of them at most, counting the questions to
  join; what does not fit waits. While the quality is not green, what goes to implied numbers waits, and whoever approves
  the sends hears it once.

## 0.67.0 (2026-11-25)

- WhatsApp usernames: the site learns the phone behind each identifier, puts it back when a webhook lacks it, and moves what
  a person joined and said no to when they change their number (`<plugin>_marandu_number_changed`).

## 0.66.0 (2026-11-25)

- What a plugin can know of its notices: `api::item_reaches()`, the callback `<plugin>_marandu_notice_done`,
  `api::value_limit()`, `api::notices_cancel()`, `api::bulk_withdraw()` and the callback `<plugin>_marandu_bulk_item`.

## 0.65.0 (2026-11-25)

- Joining by WhatsApp with one touch (`api::ask_to_join()`): whoever left their number and their permission in a page of a
  plugin gets «You asked to receive notices from … by WhatsApp. Is that right?» with «Yes» and «No»; with yes they join, with the proof
  of where and when they gave permission, and with no they are not asked again. Once per number and plugin, with a limit a
  day (`joinaskday`, 150), and only where the site switched on the notice `join`, whose template has no link.
- `api::item_channels()` also says, on WhatsApp, since when a number was asked and whether it said no.

## 0.64.1 (2026-11-25)

- A post of the channel that was said no to comes back only if its day, its hours or its place changed, unless a person asks
  for it (`$again`, in `api::channel_post()`): another name, another picture or no link are not a reason to be asked again.
- A post that was accepted may be taken back, from the page of the channel, until it goes out.

## 0.64.0 (2026-11-24)

- A message for a family can go out later: beside «Send», the day (those the department works) and the hour, with the next
  opening first. It goes as if its author sent it then, with their signature, once. It does not go by itself if the family
  writes first, if by then the 24 hours are over (it may be an approved message, at any hour), or more than an hour late:
  it waits, says why, and its author hears of it. What waits is above the box: send it now, change it or take it back.
- An approved message can be kept without offering it (`hidden`, in `--templates-info`).
- A message without an answer from Chatwoot is looked for in the conversation before it is tried again.

## 0.63.3 (2026-11-24)

- In the version for the channel of WhatsApp, a link that its plugin marked for Telegram (`d=telegram`) says WhatsApp, so
  each plugin counts from where each person came.

## 0.63.2 (2026-11-24)

- What an approved message is for goes beside its title when it fits, and the second group of messages shows sooner.

## 0.63.1 (2026-11-24)

- In the message of an approved one, Enter stays where it is and the page says why: pressed twice, as to leave a blank line,
  it sent the message half written. From the other gaps it goes to what is still missing, and never to the button. A text
  pasted in several lines is joined with its punctuation, and the page says that it goes out as one paragraph.
- What is half written stays, for each person, until it is sent: with another message, another conversation or Escape.
- Writing after the 24 hours scrolls as a whole, with the text of each message also on a phone and the internal note always
  in sight; the price goes once for each group, and whichever costs something else says its own.
- The name of a gap reads within its sentence («a las hora», not «a las la hora»).

## 0.63.0 (2026-11-24)

- «New conversation» (and writing to someone after the 24 hours) tells the approved messages apart at a glance: the ones
  where whoever sends them writes the message, with a box to write in on their card, and the ones that come written, with
  their text whole. Choosing one of the first leaves the caret in the message, in a box as the one of any chat, also on a
  phone; a text pasted with line breaks loses them without a word, Enter goes to what is still missing and then to the
  button, and a stop at the end is not repeated. Which gap is the message, the organisation says (`write`, in
  `--templates-info`), or else it is the one whose example is as long as a sentence.
- The approved messages, the saved answers and the people are asked for again on opening «New» and every five minutes: a
  page left open shows the cards as they are now.
- The picture of «Propose an improvement»: what a closed `<details>` hides no longer shows, no shadows painted inside the
  boxes, the icons made with a mask as they are, and the SVG images with no size of their own.

## 0.62.1 (2026-11-24)

- «Propose an improvement» takes its picture on the pages with colours of today: html2canvas stopped at the first
  `color-mix()`, `oklch()` or `lab()` and the proposal went without a picture. The copy it draws has them as `rgba()` now,
  and not the shadows of the boxes with round corners, which it painted inside the box too.

## 0.62.0 (2026-11-24)

- «Nothing to answer. All up to date» is only said of what is up to date. The page of the conversations (the list, the
  trays, the start) and the card of «Your work» say «Not checked since…» when the copy of the conversations is more than
  ten minutes old, when a message of a family waits in the site because Chatwoot did not take it, and when the page itself
  gets no answers; with conversations that do wait, both things. The card no longer goes when Chatwoot cannot even be asked
  who is who: it stays and says it.
- The copy was called up to date when it was not: after more than an hour without Chatwoot, the pass of the page brought
  only the last hour and left a hole (it goes back to the last good pass now), and an answer that was not a list, such as a
  page of maintenance, counted as no conversations (it is an error now).

## 0.61.2 (2026-11-23)

- «Propose an improvement» on a page that prints itself without the header of Moodle, with a policy of content that
  allows no scripts in the page: `api::proposal_assets()` gives the script and the styles to link (`proposal/proposal.css`,
  with plain buttons for a page without Bootstrap) and the data to print inside
  `<script type="application/json" id="marandu-proposal">`, which the script reads: its texts, the site and the key of
  the session.
- The guide «Attend» with «Propose an answer», «Propose an improvement» and the waiting after an approved message
  (21 pages).

## 0.61.1 (2026-11-23)

- The same as 0.61.0, with the description of a parameter that was missing, and html2canvas left out of the search of
  secrets (`.gitleaks.toml`): its minified tables of data look like keys.

## 0.61.0 (2026-11-23)

- «Propose an improvement», a piece every tool of the site can use: a button opens a layer with a picture of what the
  person sees of the page, drawn in the browser (nothing outside the page), where they mark with a finger or the mouse
  what they would change and say how. It is kept in the site with who, when, the tool and its version, the screen and
  its address (table `local_oksigeniamarandu_proposal`, the picture in the file area `proposal`, only for whoever
  reads them). The text generation of the site, if there is one, puts it in a line and says which tool it is about;
  the people the site chose hear of it by Telegram with the picture (notice «Proposals of improvement», following that
  of the conversations). They read and close them on their own page (`proposals.php`), or from the command line:
  `cli/proposals.php --pending --json --files=DIR`, `--done=ID --note="…"` and `--people=` to choose who receives
  them. A tool puts the button with `api::proposal_button($component, $screen)`, or loads the piece with
  `api::proposal_js()` and marks any element with `data-marandu-proposal="<component>"` and `data-screen`. In the
  conversations it is at the foot of the rail, and on the pages of Marandu, by «The panel». The drawing of the page is
  html2canvas 1.4.1 (MIT), loaded only when someone asks for it.
- The rule of marketing keeps the exceptions of the organisation: a notice switched on by hand for WhatsApp while Meta
  counts it as marketing stays on, also when its template moves or goes to Meta again; switched off by hand, it is no
  exception any more. The update keeps as exceptions those on now while in marketing. `cli/setup.php --status` says
  them.
- The review of a post of the channel says the hours of the small hours it has (from 0:00 to 5:59), such as an event
  of a calendar saved at 00:30 by mistake.
- After an approved message sent from the conversations, the page waits for the family again when it is read later:
  Chatwoot does not keep which approved message it was, and the page offered another one as if nothing had been sent
  (a conversation taken up again with an approved message, and then no way on). Moodle keeps it now (field `template`
  of `local_oksigeniamarandu_convmsg`). The waiting says that, meanwhile, only another approved message fits.
## 0.60.1 (2026-11-23)

- The same as 0.60.0. The check of GitHub of the version could not put back its copy of the plugin over the
  files of git that git now writes read-only; it gives them write permission first.

## 0.60.0 (2026-11-23)

- «Propose an answer» in the conversations of the team: a button beside the saved answers writes a draft of the answer
  with the text generation of the site (the AI subsystem of Moodle, whichever provider the site has switched on). The
  draft takes the last messages of the conversation, what is known of whoever writes (the family records, the marks of
  the team and what other plugins say) and what the organisation wrote down for every answer and for each department.
  What the person already wrote in the box goes as a hint. The draft lands in the box with a band that says it is a
  proposal, with «Another one» and «Back to what I had»; the person reads it, changes it and sends it: it never goes by
  itself. Only inside the 24 hours, when one can write freely; without a provider, the button is not there. The first
  time, the policy of the site on AI, as Moodle asks of each person. A slow provider says so after a while, and one that
  fails says it and leaves the box as it was.
- What the organisation knows: a page of its own (one box for the whole organisation and one for each department, each
  kept when one leaves it), or `cli/chat.php --knowledge=<file>` and `--team-knowledge="Department=<file>; …"`.
  `--status` says whether the site can propose answers and how long each knowledge is.
- Other plugins add what they know of whoever writes with the callback
  `<component>_oksigeniamarandu_chat_context(string $phone, int $userid): array`, plain lines, only what that user may
  see.
- A post of the channel that changes while it waits for review takes the place of its old review: the two old
  messages are deleted before the new review goes, or, older than Telegram lets a bot delete, the old question says
  that the new one is below. Before, each change left one more review in the chat of whoever reviews.
- The guides of the staff in PDF, made again on the screen of today: «Attend» (20 pages) adds what happened before a
  person came (the note of the assistant of the centre, where it passed the conversation, whoever of the team already
  talks with the family), «It did not arrive», writing down a call, the saved answers and the hours of each department;
  «Coordinate» (9 pages) adds who opens the conversations and what each one sees, and the hours and closed days of
  each department.

## 0.59.0 (2026-11-23)

- The values of a notice can be a function of the language, `fn(string $lang): array`, in `api::notify()`,
  `api::notify_child()` and `api::ask()` (which also takes `lang` now): Marandu calls it once for each language, with
  that of each person (the one they chose on Telegram, else the one the plugin asked for, else that of the site), so
  that the text and its values go in the same. With values given as they are and a language, the whole notice goes in
  that language, also to whoever chose another on Telegram: before, the text went in theirs and the values in the
  plugin's. The queue reads the language of the notice first, also when it closes a question.
- `api::close_codes()`: the codes of an item that nobody has written yet stop working; what joined with them stays.
- `api::unlink_adult()`: an adult who leaves the family records. The numbers and chats that stand for that adult there,
  and for no other adult, stop getting the notices of the items of a plugin; a number shared with an adult who stays
  keeps them. Marandu now forgets the adult after the observers of the other plugins, so that theirs can still ask.
- `api::same_contact()`: which accounts and adults of the family records already get the notices of each item on the
  same active number or chat, so that a plugin does not have to read the tables of Marandu.
- The links of a plugin that was uninstalled are forgotten once a day (task «Forget the links of plugins that were
  uninstalled»). A plugin whose folder is missing but that is still installed keeps them.

## 0.58.1 (2026-11-22)

- A helper of the tests of the hours by department no longer shares its name with a method of PHPUnit 9, which made
  the tests fail on Moodle 4.5.

## 0.58.0 (2026-11-22)

- Hours by department in the conversations of the team: a canteen does not open when the office does. Each department
  (a team of Chatwoot) can have a week of its own, set with `cli/chat.php --team-hours`, all of them at once: «;»
  between departments, each «department=days hours», the department by its name in Chatwoot, the name it is shown with
  or its number; days by their names in English, Spanish, Portuguese or Arabic, whole or short, alone or as a range
  (`mon-fri`, `lun-vie`, `seg-sex`), then the hours of those days, one span or several (`9:00-14:00,16:00-18:00`); the
  days not written are closed. Example: `"Canteen=mon-fri 7:30-15:30; Admissions=mon-fri 9:00-14:00,16:00-18:00;
  Office=mon-thu 8:00-14:00, fri 8:00-13:00"`. A department without one keeps the hours of the inbox, as before; empty,
  none has its own. `--status` says the hours of the inbox and of each department, with its closed days ahead and the
  days with other hours.
- The calendar of closed days says more: an event that starts with the name of a department and a colon is only for
  it. «Canteen: closed» (any word of the closed days after the colon) closes only that department that day; «Office:
  8:00-12:00» gives it other hours that day. A general closed day closes every department, as before; what the calendar
  says of a department that day wins over it.
- Where the hours of each department count: the wait of each conversation, in the hours of its department (also in
  «Your work», whose «out of hours» is now about the departments of the person); the notices to the team, which only go
  in the hours of the department of the conversation; «Remind me», whose day starts when that department opens; and the
  automatic messages out of hours, marked with the moon by the hours of the department.
- On the screen, with departments of their own hours: the box «Out of hours» of the rail when every department of the
  person is closed, with when the first opens; otherwise, each closed department says on its tray when it opens; in
  the start, the table of the whole centre says how each department is now («Open until 15:30», «Opens tomorrow at
  7:30»), and whoever does not see the whole centre gets their departments, each a way into its tray; and a quiet band
  in a conversation whose department is out of hours while the person's are open. The page gets `teamhours` (the
  departments with something of their own, each with its `id` and its hours), and the hours have several spans a day
  (`spans`) and days of their own (`special`).
- For the bot of the menu, `local_oksigeniamarandu_whatsapp_context` returns `teams`: each department with `id`, `name`,
  `internal`, `open` (now), `opensat` (when it opens next, 0 if open) and `opensattext` (short, in the language of the
  site: «mañana a las 7:30», «el lunes a las 9:00», «hoy a las 16:00»); none without the conversations of the team, or
  if Chatwoot does not answer.

## 0.57.2 (2026-11-22)

- The page for the channel of WhatsApp copies the text as the checks of Moodle 4.5 ask: without a native promise and
  without a callback inside one (0.57.1 and 0.57.2).

## 0.57.0 (2026-11-22)

- The channel of WhatsApp, with the same posts as the channel of Telegram. Meta has no official way to post in a
  channel of WhatsApp, so a person does it, with help: when a post goes out in Telegram, whoever publishes in WhatsApp
  gets the new notice of Marandu «Post for the channel of WhatsApp» (`channel_whatsapp`, by WhatsApp and Telegram, asked
  for: neither the quiet hours nor the notices a day hold it back). On WhatsApp, inside the 24 hours, the post itself
  (its animation as a video, or its image, with its text below), ready to forward to the channel, and the notice with
  the link to its page after it; outside them, the template with its button. On Telegram, a card with the image and the
  button. Whoever has neither gets it in the bell and on the app (message provider `wachannel`).
- The page of each post (`wachannel.php`), for the phone: how it looks in WhatsApp; «Share on WhatsApp» with the Web
  Share API (the file and the text, which is copied too), where the browser shares files; by hand, «Save the image» or
  the video, «Copy the text» (with the box of the text if the clipboard refuses) and «Open the channel» (or WhatsApp
  Web); and «It is published», which writes down who and when, stops the notices that had not gone and changes those of
  Telegram to say who did it. If the image or the animation has something made with artificial intelligence (`'ai' =>
  true` in the content of the post, or `"ai": true` in the `plantilla.json` of its card), a line says to label it in
  WhatsApp; otherwise, nothing.
- The text for WhatsApp (`local\watext`): *bold*, _italic_, ~struck~ and `code` from the entities of Telegram, a link
  in a word after it in brackets, nothing of the richer marks, and a mark of the text itself at the edge of a word
  changed for the character that looks like it, so that it never breaks a format. The button of the post goes as its
  link after its label, through `go.php?w=` (and the shortener, if the site has one), counted apart and with
  `utm_source=whatsapp`.
- One reminder, three hours later, in the hours of the channel, to the same people, if nobody marked it. What is not
  published in WhatsApp holds nothing of Telegram back, and the pace of the channel is already that of Telegram. A post
  taken out of Telegram no longer waits for WhatsApp, and whoever had published it there is told to delete it.
- On the page of the channel, a folded card «Channel of WhatsApp»: on or off (on, its notice is switched on for
  WhatsApp and Telegram), who publishes (a chip for each person who may review, and anyone else by username or email;
  nobody, whoever reviews on Telegram), its name and its link (only `https://whatsapp.com/channel/…`). Each post that
  went out says whether it is in WhatsApp, with its visits from there; «Your work» says what is missing there.
- `cli/setup.php --whatsapp-channel=0|1`, `--whatsapp-channel-people=`, `--whatsapp-channel-name=` and
  `--whatsapp-channel-url=`; `--status` says how it is.
- For other plugins: `api::whatsapp_channel()` (link and name of the channel of WhatsApp), `whatsapp` in
  `api::channel()` beside the link of Telegram, which does not change, and `whatsapp` in `api::channel_stats()`.
  `api::notify()` takes `caption` (a message made to be forwarded, which goes under its `video` or its image inside the
  24 hours) in its `$rich`.
- The links of the channel were not shortened with a shortener that only takes the fields as a form: they go now as
  `application/x-www-form-urlencoded`, joined with `&`.
- New table `local_oksigeniamarandu_wapost`, in the privacy provider (who marked a post published, and when).

## 0.56.0 (2026-11-22)

- A student of age: the day of birth comes from the common record of families (Oksigenia Family 0.3.40 on), so
  `cli/chat.php --adult-students=1` is enough; `--birth-field` stays for a site whose record gives none, or without it.
  `--status` says where the day comes from.
- `local_oksigeniamarandu_whatsapp_context` gives `accounts`: the accounts in the management programs of the centre of
  the one active adult of the number, as the record of families keeps them (Family 0.3.40 on), always half hidden (the
  username but its last five characters; the email but the first three and last two characters before the @, and the
  domain). With no adult, several, or an older record, none.
- A student of age: in «New», their line is only their own group («2.º Bachillerato»), not their family's; the label
  says only «Of age», beside the name in the file too (the site does not know whether they are a boy or a girl, and
  «In the centre» already says they are a student).
- «Already with…»: «Pass it to…» first, «See it» and «Not now», which keeps the band away from that conversation for
  that person while the tab is open; «I'll handle it» stays only once, under the conversation.
- «Did not arrive»: the bands sit on a sheet of their own, so the thread no longer peeks above them; the message that
  did not arrive, with its border, its sign and its line in the same charcoal as the list and the band.
- «Log a call»: one label, «A line, if you like», with a short example for both cases; on a phone the sheet comes from
  below, over a veil. The approved message after a call nobody answered fills its gap only with what the file says
  surely (the one place the family asks for); otherwise the gap stays empty with its name, never an example.
- On a phone the chips of the head (department, who has it, «Pass to…», the call) go to the next line when they do not
  fit, whole, instead of being cut with «…».

## 0.55.0 (2026-11-22)

- What does not arrive by WhatsApp, in sight: the index keeps when the last message of the team failed (`failedat`, from
  the webhooks of Chatwoot and the passes), until a later one goes out or the family writes. The list marks the
  conversation «Did not arrive», in charcoal (never the red or amber of waiting), and the conversation opens with a band
  that says why in plain words (the codes of Meta 131000, 131026, 131042, 131047, 131048, 131049, 131050, 131053 and
  131056; any other, «WhatsApp did not deliver it»), the number to call and «Log a call». The line under the message
  says the same. An approved message that did not arrive is no longer «waited for».
- «Log a call» in two touches: «They answered» or «No answer», and a line of what was said if one wants. It stays as a
  note in the person's name (`local_oksigeniamarandu_chat_call`), marked with the content attribute `marandu_call` and
  kept in Moodle too, and the page draws it as a call. Nobody answered and the 24 hours are over: the approved message
  for it, ready in one touch (`cli/chat.php --call-template`, `chat_llamada_sin_respuesta` if not given).
- «Already with…»: with the common record of families, a conversation shows who of the team has another one of the same
  family (open, with the menu or put off), in which department, with whom and the last thing said (only to whoever may
  open it), with «See it», «Pass it to…» and «I'll handle it» (`held` in `chat_contact`).
- A student of age beside the adults of their family, never instead of them, in «New» and in the file, labelled
  «Student, of age»: `cli/chat.php --adult-students=1` with `--birth-field=<short name>`, the field of the profile with
  the date of birth (the record of families keeps none), and the mobile of the profile. Off by default.
- The waits show on the list of a real site: the screen read `waitingsince` and the server gives `waitsince`.
- What the families get by themselves, reread to sound like a person: leaving no longer says «we will not write to you
  here any more» (the team still answers; what ends is the notices); the bot of Telegram says that its chat is only for
  notices and to write or call as usual, instead of «nobody reads what is written»; writing after leaving asks «Would
  you like us to send them again?»; the welcome, the code that does not work, sharing the number and the closed
  questions, in shorter words. In every language of the families.

## 0.54.1 (2026-11-22)

- The role of the chat goes to every person of the account who does not have it, also to whoever opened the chat by
  another role: closing the chat to every account no longer leaves them out until the next minute.

## 0.54.0 (2026-11-22)

- Nobody opens the conversations by default: the capability `local/oksigeniamarandu:chat` no longer goes to every
  authenticated user. A role of the site gives it to the people of the account of Chatwoot with an account on the site
  (the role of the plugin, «Conversations team», made when connecting; or one of the organisation with
  `cli/chat.php --access-role=<short name>`, which also takes the capability away from every account). Whoever joins
  the account gets it within a minute, and whoever leaves loses the one given so. `--status` names who cannot open the
  chat and who has no account with that email.
- What Meta counts as marketing stops going by WhatsApp: when Meta moves the template of a notice there, the notice
  goes off for WhatsApp by itself (it goes on by Telegram), and comes back when a text of it is approved as utility.
  One switched on again by hand stays. «Which notices go out» says it, with the price of each category. The approved
  messages in marketing are not offered in the conversations either («New», «Pick up again»). `cli/setup.php
  --marketing-off=0` leaves everything as before.
- What WhatsApp costs this month, for the monthly limit: each template at the price of its category, the plain texts
  inside the 24 hours past the 1,000 Meta gives free each month to a number (since October 2026, when Meta also started
  charging utility templates inside the 24 hours), and Meta's own figure for the month when it is higher. The spend
  shows the service messages with their cost once they have one.
- The notices of the spend and of the sends to many (one waiting for approval, how the one asked for ended, the budget
  passed) go by a provider of their own, «WhatsApp spend and sends to many»: whoever asks for a send from another plugin
  may not open the chat.
- On updating, the rule applies once to what is in marketing now; an exception is switched on again with
  `cli/setup.php --notices=<component/notice> --channels=whatsapp`, which now also takes a single notice.
- The general notice in Spanish without addressing anyone as «tú»: «Aviso de {{1}}: «{{2}}». Se puede leer entero en
  el enlace.»
- The names of who drew or reviewed each piece, out of the code and of this file.

## 0.53.1 (2026-11-21)

- The guide «Attend» with the messages of the team (16 pages): «Messages of the team», «Writing to somebody», the board
  and the phone; «Coordinate» names their notice on Telegram.
- In the messages of the team, «Share a conversation» instead of «Pass a conversation»: it only shows it, while «Pass
  to…» in a conversation with a family hands it over.

## 0.53.0 (2026-11-21)

- Messages of the team, in «Within the team» next to the board: between two people, and one conversation for each
  department, which whoever is in it sees (with a line when somebody comes in or leaves). Never seen by a family: the
  violet of the team, a plain surface, a band that says who sees it and square faces. A message is a text or the card
  of a conversation with a family, to pass it on. The bell, the desktop, the app and Telegram tell of it (the notice
  `team`, switched on wherever that of the conversations is), once until it is read or half an hour passes.
- An account that passes to another person, or is deleted, takes its conversations between two people with it.
- The poll of the screen brings the counts of the board, which it computed but did not declare: the board now moves by
  itself.

## 0.52.1 (2026-11-21)

- The guides of the staff, on the screen of 0.52: «Attend» (14 pages, with «Within the team» and «Who they are and the
  address book») and «Coordinate» (8, with the spending and the approvals).
- The notifications of Marandu carry its icon, so that the app shows it instead of a generic pencil.
- The search hint fits the box, and the count of a send going out says it is of both channels.

## 0.52.0 (2026-11-21)

The conversations, from a review with the people who use them:
- The start puts yours first: what you have to answer, what waits for your approval, the board for you, and only then the
  whole centre, in a sentence and a table. The legend of colours folds away and remembers it.
- Passing on goes in two steps, with an optional note; passing on and resolving can be undone for five minutes, from the
  line in the conversation or from the notice, unless somebody else takes it or writes in it.
- The approved messages say what each one costs in cents, in the colour of its category, and name the gaps still to fill.
- Approving a send to many shows the spending of the month with what it adds, each channel with its count, and why it
  waits; rejecting asks why, with three reasons of one touch. What was decided stays on top, with who decided.
- Searching says where it searched, and the results go in open and resolved; the 24 hours fold away when one only reads.
- «I'll take it», «Back to the classroom» (or «to the platform»; `chathomekind` says which), the history back to past
  months, «Take up again» with the date of the last message already in its gap, the focus of the menus and Escape, and
  touches of 40 px on narrow phones. The board notice of Telegram says «I've seen it», as the screen.

Notices and the server:
- Writing no longer takes back an opt-out: the number of the notices is also the one of the office. Whoever said no to
  everything and writes again is asked, once a month at most, «do you want the notices again?», with two buttons; the
  «yes» brings them back with their welcome.
- A number the centre checked for adults of several households shows all of them, saying that it is of several families.
- `api::conversation_url()`: the open conversation of the team with an item of a plugin, to answer there.
- `api::account_reassigned()`: an account that passes to another person inherits nothing of Marandu from the old one.
- `api::item_channels()` says since when each channel joined (`since`), as old as its newest chat.
- The monthly cap counts each template by its category; Meta's 131050 (the person stopped the marketing of the business)
  is their «no» to the marketing templates, which are no longer tried.
- «Conversations» in the main navigation of whoever attends them, and in the panel.
- The pages of Marandu on browsers without color-mix() (the classroom boards with Chrome 93): plain colours instead of
  transparent backgrounds and borders in the colour of the text.

## 0.51.1 (2026-11-21)

Security and privacy, from a review of 0.35 to 0.51:
- A notice declared with 'ownjoin' (the approval of a login) only reaches the chats a user joined with a code of its own
  plugin, never those joined from the account settings or for another plugin (`api::OWNJOIN`). Codes can expire
  (`invite(..., $validfor)`, always a new one); the code of a user lasts a day; whoever has a new phone joined to their
  account hears it by email. `api::own_chats()` and `api::unlink_chat()` to see and take away the chats of a plugin.
- The conversations of the team: being passed one no longer lets you see it for ever; a reminder does not take a
  conversation from whoever has it now; starting a new one does not bring in one of another department; favourites and
  the family card only point to what the person sees; an email shared by several accounts is no person of the chat.
- Opt-outs: joining with the code of a plugin takes back only the «no» to that plugin; the plugins hear the scope of an
  opt-out (`marandu_optout`, sixth argument); a text to every chat of an item skips the chats that said no to it; a number
  only typed in the family file is not shown as that family.
- A send to many is decided once, though two decisions arrive at once; only whoever asked takes it back; the question to
  the others closes.
- The webhook keeps and passes on only what is of the number or the account of the site.
- The privacy provider declares and deletes what the index of the conversations keeps of a number.

Fixes:
- The update to 0.51.0 also closed the questions that still waited: they would go out with buttons that answer nothing.
  A question closed while the queue sends stays closed; pressing a button of a closed one says so on Telegram.
- The closed days of the calendar and the limit of the notices of the chat last as long as they should; Chatwoot down is
  asked again a minute later, not on every page.
- Reminders come back even if the list of Chatwoot fails; a send with nobody to approve it goes to the administrators.
- Logos of a palette (8-bit PNG, GIF), and the logo in the pictures of the page of the channel.
- The guides of the staff, in the language of the person or in English.

## 0.51.0 (2026-11-21)

- For the approval of a login from the phone (the factor of Oksigenia Aty): the label of an answer can come from a value
  of the question ('optionlabels'), as the numbers to choose from; up to four answers, which WhatsApp shows as a list;
  'freeonly', a question that never goes with a template, only inside the 24 hours on WhatsApp.
- A question closes: answered elsewhere (`api::close_question()`) or when its time is over, what has not gone does not go,
  a late answer does not count, and on Telegram its message says «Answered» or «Time is over», without its buttons.
- `api::reaches()`: whether a notice would reach a user now, without sending anything.

## 0.50.4 (2026-11-21)

- Who hears when the month reaches its spending limit or a channel stops: one or more addresses, separated by commas.
- `api::ask(..., $urgent)`: a question that cannot wait, such as whether a login is theirs, goes at once, in the quiet
  hours and over the notices a day too.

## 0.50.3 (2026-11-21)

- The wizard shows the test message that will really reach the phone: on a real account, the general notice of the
  site with its line of test, not the sample of Meta in English.

## 0.50.2 (2026-11-21)

- The PNG copy of a logo drawn in SVG is made: the browser fetched it at an address Moodle does not serve (without its
  size and the revision of the theme), and got nothing.
- The test message of the wizard on a real account: the sample template of Meta only exists in the test accounts; without
  it, the general notice of the site goes, once approved, saying it is a test. The hint about the five phones of the test
  number shows only with a test number.

## 0.50.1 (2026-11-21)

- «May be the same family» once: its block, not a hint in the row of the family as well.

## 0.50.0 (2026-11-21)

- «Who is it?» with several marks at once (family, staff, supplier, former pupil, other): each with the line it needs
  (what they do, what they offer and their company, their year, what they are for the centre), written where it is
  read and kept by itself; the face in the lists, the first marked or the one chosen; the family of the records comes
  by itself. The lists, the header of the file and the address book show every mark.
- A change of a contact made in Chatwoot itself reaches the conversations of it, by its webhook.

## 0.49.1 (2026-11-21)

- Choosing who sees the spend and approves keeps each touch by itself, says who sees it now, and never leaves it to
  nobody; «Done» folds it.
- Why a send waits comes from the same figure as the bar: the budget spent already, or spent with this send.
- The − and + of the plates of hours and of the steps, drawn instead of letters, so that they sit in the middle.

## 0.49.0 (2026-11-21)

- The sends to many: a plugin asks what one would cost (`api::bulk_quote()`) and asks for it (`api::bulk_request()`);
  it goes now by the usual queue or, if it costs more than the threshold of the site or the month has no budget left,
  waits for approval, which comes from the bell or from Telegram (approve, reject with its why, or send only by
  Telegram, free). `api::bulk_state()`, `api::bulk_cancel()` and the callback `marandu_bulk_decided`. Only to whoever
  joined and did not say no.
- What WhatsApp costs this month, read every hour from Meta (`pricing_analytics`): on the home of the chat, by
  category and day by day, against the budget of the month, with a word at 80 % and 100 %; the threshold and the
  budget with − and +.
- Only the people the site chooses see the spend and approve (from the home, by whoever administers the platform);
  until it chooses, whoever has `local/oksigeniamarandu:bulkapprove`.
- `api::notify(..., $only)`, to send by one channel only.
- On a phone, each department of the home in its own lines.

## 0.48.1 (2026-11-21)

- The label of the card of leaving, shorter so that it keeps its size: «Para volver, escríbannos».

## 0.48.0 (2026-11-21)

- The confirmations, with a card: whoever joins, changes channel or leaves gets, in the chat, a card with the colour,
  the name and the logo of the organization, and a warm text below it. Without the cards (switched off, a server
  without GD, a language with letters the font has not), the text goes alone. A second code from the same chat is not
  welcomed twice.
- The logo of the site on every card, also on those of the channel; a logo drawn in SVG gets a PNG copy from the
  browser of whoever administers, the first time they open a page of Marandu.
- `api::confirm_channel()`, for the plugins that let a person choose their channels, and `api::set_optout()` with
  only one channel.
- Writing again takes back a no only from the day after: the thanks that answers the confirmation is not a change of
  mind. The opt-in word works at once.
- The name of the organization inside a sentence («del Colegio Monte Lirio»), on the page of the channel and with
  `cli/setup.php --org-of`; and `--confirm-cards`.

## 0.40.1 (2026-11-20)

- The review of the card of the family: the legend shows the stages together, by age, and the shapes apart; the foot
  of the card says the number matches but nobody confirmed it; «this chat» only when the family has more than one adult;
  and the thread stays at its end when the box to write grows, as when a file is chosen.

## 0.40.0 (2026-11-20)

- Who writes, from the common record of families (Oksigenia Family, 0.3.34 or later, if the site has it): the list
  says «Family of Pablo (5.º B) and Sara (1.º A)», the creature of the contact has a ring with the colour of the stage
  of each child, and the card shows the family, its children with their group and stage, and its other adults with
  their conversation. A number nobody confirmed still counts, as a hint, and the card says so.
- The stages are data of each organisation (`cli/chat.php --stages`): their name, colour (also for a dark page) and how
  a group is known to be of each, by the stage the record guesses from it or by a pattern; «PRI 5º B» is shown as
  «5.º B». The legend at the foot of the trays shows the stages of the organisation.
- The list shows what was said, without the signature on top.

## 0.39.0 (2026-11-20)

- The people of the team hear on the phone (the app) and in the bell of the site, never by email: whoever has a
  conversation, when the contact writes; the people of its department, when nobody has it and the contact starts
  waiting; whoever it is passed to; whoever is named in a note, and everyone in a department named in one (as a bot
  that warns of long waits does). Only in the hours of the team, but what is passed or named; never to who did it;
  once in ten minutes for the same conversation. The notice opens the conversation, also inside the app.
- Files: the page sends a picture, an audio, a video or a document (up to 16 MB) with its text and signature, or in a
  note; and what comes is served by the site to whoever sees the conversation, so it opens inside the app too.
- In the Moodle app, the link of a notice of the conversations opens the page inside the app with the session
  started; no entry of its own in the menu.

## 0.38.1 (2026-11-20)

- The signature of each person is the one they have in Chatwoot (their profile), as it is: some sign only with their
  department. Only whoever has none signs with their first name and their first department. It needs the platform app,
  which reads each profile with its own token.

## 0.38.0 (2026-11-20)

- For a number that joins the API from the app of WhatsApp Business (coexistence): the site keeps, as they come, the
  chats and contacts Meta sends once in the day after (`history` and `smb_app_state_sync`), and `cli/history.php` asks
  Meta for them, says how far they came and writes them in one file, in order and without repeats.
  `cli/chatwoot/import_history.rb` brings that file into an inbox of Chatwoot: each chat a resolved conversation with
  every message at its date, written directly, without webhooks, bots or sending to WhatsApp; it can run twice.
- What a person writes in the app of WhatsApp Business of the number (Chatwoot keeps it as an echo) is an answer of a
  person in the conversations: it ends the wait, and says it came from the phone.
- `cli/chat.php --status` tells the people of the team apart from the automatic users.

## 0.37.2 (2026-11-20)

- The lines of Chatwoot about what happened in a conversation are said as the page says things, with first names and
  the departments as people write them: «Ana passed it to Recibos», «Luis took it», «Ana marked it resolved». The
  «unassigned» that comes with passing to a department does not show; lines it does not know stay as they came.
- The name at the foot of the trays is the first name and the first surname, whatever the order of names of the site.
- The card of admissions of Eguahe goes beside a conversation only for the people of its team, below «Who is it?», and
  measures what its content.
- The background with the colours of the organisation keeps thin stripes far apart with fewer than four colours.

## 0.37.1 (2026-11-20)

- The review of the page of the conversations: the gaps of an approved message go inside its sentence, as the family
  reads it; no space between a mention and the sign after it; who read it sits on the paper, not across the margin of
  the notebook; the signature of the person fits in two lines; and on the phone the saved answers keep their name.

## 0.37.0 (2026-11-20)

- The conversations of the team (`chat.php`): where the people of an organisation answer its WhatsApp, over an account
  of Chatwoot. Trays for what is yours and what nobody has yet, and one for each department; each list in three parts
  (to answer, waiting for the contact, resolved today); answering with your signature on top, internal notes with
  mentions, keeping a conversation, passing it to a department or to a person, resolving it; the window of 24 hours,
  after which only an approved message of the inbox can be sent; saved answers; who of the team read the last message.
- Departments are the teams of Chatwoot, and a person is the user of Chatwoot with the same email as in Moodle. The site
  filters who sees what: the administrators of the account and whoever has `local/oksigeniamarandu:chatall` see
  everything; the rest, their departments and what they have. An administrator of the site who is not a person of the
  account only reads.
- The wait counts from the first message of the contact after the last answer of a person (a bot does not end it), and
  only in the hours of the inbox, without the closed days of a calendar of the site (an iCal; its events starting with
  «Closed» or «Bank holiday», words of its own).
- With a platform app of Chatwoot, each person answers, keeps and passes as themself there too, with their own token;
  without one, the site writes with the token of the connection and the signature says who it was.
- An index of the conversations in Moodle, kept up to date every minute, from the page every few seconds and, with the
  webhook of the account, at once (signed and checked). Messages stay in Chatwoot.
- `cli/chat.php` connects the account (tokens from a file or the standard input), creates the webhook, says which
  departments are internal and which users are a bot, and the calendar of closed days.
- The card of the contact can show the card of another plugin in a frame, as a «Dashboard App» of Chatwoot gets it:
  the one of admissions of Oksigenia Eguahe.

## 0.36.0 (2026-11-20)

- What the site answers itself on WhatsApp (the words to join and leave, with or without a code, and the buttons of its
  questions) is no longer passed on to the other address of the webhook: a bot of the shared inbox would answer it too.
  Everything else goes on as it came.
- The web service `local_oksigeniamarandu_whatsapp_context`, for the bot of a shared inbox: what the site knows of a
  WhatsApp number. Whom it joined with, the last notice the site sent it (plugin, notice, label and when) and, for a
  message given, which plugin of the site answered it or kept it. So the inbox sends a reply to a notice straight to the
  people of that plugin, and keeps quiet where a plugin already answered. It needs the new capability
  `local/oksigeniamarandu:inbox` and comes in the service «Oksigenia Marandu, shared inbox».

## 0.35.0 (2026-11-20)

- «Also pass on to», in the settings of the webhook: an address that gets everything Meta sends to the site, as it
  came and with its signature, after the site does its part (joining, leaving, the statuses of what it sent). For the
  shared inbox where people answer the chats, for example: Meta calls only one address per number. If the address does
  not take it at once, an ad hoc task tries again later.
- Meta sends what it says of the templates (approved, rejected, a new category) only to the webhook of the app, whatever
  account it is about, even when the account or the number has a webhook of its own. A site now takes only what is
  about its own account: two sites with the same app and templates with the same names mixed them up. And the hourly
  task asks Meta how the templates of the site are, so a site with a webhook of its own knows when they are approved.

## 0.34.0 (2026-11-18)

- `cli/setup.php`, for whoever hosts many sites: connects the bot of Telegram with its token from a file or the standard
  input (never from the arguments), switches on the notices of the plugins given for a channel, and shows how the site
  is. The same checks as the page: the same bot with a new token keeps everyone, and another bot, when people joined
  the one of now, is changed only from the page.
- What families read (the page to join by WhatsApp, the replies, the menu of the bot and its answers) in Portuguese of
  Portugal and of Brazil, and in Arabic, for the families who choose those languages. Moodle uses them when the site
  has the language pack.
- The page to join by WhatsApp, when nothing changes, says to ask whoever sent the link, not the school office.

## 0.33.1 (2026-11-16)

- Meta now keeps the number and the templates of a business in two accounts: the WhatsApp account and the messaging
  account. The wizard checks that the token reaches the account of the templates too, and if it does not, says what to
  give the system user. The help on where the permanent token comes from lists the three things the system user needs,
  with full control: the app, the WhatsApp account and the messaging account.

## 0.33.0 (2026-11-14)

- A template Meta moved to marketing keeps that category, as Meta does not let an approved template change it. When its
  text changes, the new text goes as a new utility template, under the same name with _2, _3…; the old one goes on
  sending while Meta reviews it, the new one takes its place once approved, and the old one is deleted from Meta in the
  next hourly run. The wizard says it: «New text in review: the previous one goes meanwhile».
- An approved template whose values no longer match the text of its notice is not used until Meta has the new text:
  Meta would refuse it.
- The general notice reads as a notification of the account: «There is a new notification in your {{1}} account».

## 0.32.1 (2026-11-13)

- «The day of the channel» says «one every hour», not «one every 1 hour».
- Opting out a Telegram chat by hand: «The chat no longer belongs to that person», also in the record.

## 0.32.0 (2026-11-13)

- The page of the channel without a form: each card saves itself at a touch, and with JavaScript changes in
  its place. «What goes to the channel» saves each kind as it is touched (before, it waited for «Save changes»). «The day
  of the channel» draws the 24 hours with the time of review, that of the channel and the posts of a busy day; hours are
  plates with half an hour less and more, days are sheets of a calendar, the gap between two posts is a row of chips.
  What is set once goes in five folded cards (calendar, weather warnings, place and sky, links, cards), each saying in a
  line what it has. A card only saves what it sends: saving one no longer empties the others.
- «Quiet hours and limits», also step 5 of the wizard: the week as seven rulers of 24 hours with the quiet dark as
  night, the name of each day as the switch that quiets it whole, the notices a day and the money of a month with less
  and more, and what does not wait as switches. At most 20 notices a day for each person.
- Opting out by hand: «How did they ask?» with a button for each way, which opts out at a touch; «Another reason»
  folded, with its field. A Telegram chat is asked and told as a chat, and comes back from Telegram, not from WhatsApp.
- Every setting of the administration has its value from the install on, and those a new version brings from its
  update: Moodle no longer stops whoever installs the plugin on its page of new settings with the fields of Meta.

## 0.30.0 (2026-11-08)

- `api::channel_members($from, $to)`: how many people the channel had each day it was counted, for a series over time.
- The queue keeps the item a notice went to, and `api::notice_stats()` takes a list of items, to count those of one
  centre of a plugin.
- The card of «Your work» also shows the life of the channel: how many joined this week, and what went out this week with
  its reactions.

## 0.29.0 (2026-11-08)

- The reactions to the posts of the channel, as Telegram counts them for its bot (anonymous, by emoji, a few minutes
  late): the bot asks for them from this version on.
- The short link of a post of the channel goes through the link of the post, so that its visits are always counted by
  Marandu, with a shortener or without one.
- `api::channel_stats()`: how the posts of a plugin did (when, visits, reactions and the people of the channel that day);
  `api::notice_stats()`: its notices by notice, channel and day (queued, sent, delivered, read, clicked and failed). All
  summed, nothing of any person. Telegram does not tell bots how many saw a post, nor whether a notice was read.

## 0.28.0 (2026-11-08)

- Two cards more: the weather warning (its level in a badge of its own colour, the times of the episode and the
  areas) and the work of a class (the photo hung whole from the line of the class with two pegs, the title and the
  group). The weather warnings and the work of a class go with them, still and animated.
- «What goes to the channel»: a kind without a card has the picture of a message instead of an empty box.
- «Waiting for your review» says, under each post, its kind and when it goes out.

## 0.27.1 (2026-11-08)

- The picture of «To the channel» has its address before a photo is chosen, as HTML wants.

## 0.27.0 (2026-11-08)

- The page of the channel, after its review: what waits for a review shows the card it will have (larger at a
  touch; above its buttons on a phone); each kind of «What goes to the channel» has its card, small, with the colour of
  the organization; a bar to save appears as soon as something changes, and the browser asks before leaving with changes
  not saved; the hours do not break on a phone and the days go below; the marks of the links show only when they are
  measured; «Use the location of this device» fills the place; the levels of the weather warnings have their colour; the
  last reading of the source has its own line.
- «To the channel»: the photo first and large («Take a photo or choose it», with the camera on a phone), at once in its
  place with the title and the group under it as the channel will show them; beside the fields on a wide screen.
- A plugin can say the card of a kind of post: `'card' => 'open_day'` in its declaration.

## 0.26.0 (2026-11-08)

- `api::notify()` and `api::notify_child()` take a last argument, `string $lang`: the language to write the notice in,
  such as that of the family, if the site has its language pack; a person who chose a language on Telegram gets theirs.
  `api::language($lang)` says which language Marandu will write it in, so that the plugin writes the values of the notice
  (dates, names) in the same. Moodle reads the strings of a plugin in a language only when the site has its pack.

## 0.25.1 (2026-11-08)

- «Your work» says that a post waits for your review only once it reached you on Telegram (in the hours of review, or at
  once if it is urgent); until then, its line says when it will («2 to review tomorrow at 8:00»). Before, it said so out of
  the hours of review too, and whoever reviews looked for it on Telegram in vain. Without anybody who reviews on Telegram,
  it is on the page of the channel, in the hours of review.
- The page of the channel says the pass of the station that goes to the channel, not the highest of the week.

## 0.25.0 (2026-11-08)

- On a site with WhatsApp that already sent its texts from the wizard, the templates of the notices a plugin brings in a
  new version go to Meta by themselves, every hour, without going back to the wizard; and the new text of a template
  that changed goes as an edit of the one Meta has (approved, rejected or paused; one still in review waits).
- A text Meta would refuse (it starts or ends with a value, or its values skip a number) does not go: the wizard says why
  and «What notices go out» marks it, for whoever makes the plugin to fix it.

## 0.24.0 (2026-11-08)

- Work of a class for the channel: in a course, «To the channel», for whoever teaches it
  (`local/oksigeniamarandu:share`): a photo of a piece of work, its title, the group and a few words, without names. The
  photo is drawn again before it is kept (straight, at most 1600 pixels, as a JPEG, without what the camera writes in it).
  It always waits for a review, whatever the site says; the log says who sent it, the post does not.
- A plugin can declare a kind of post that always waits for a review: `'always' => true`.
- Every change on hover is for a mouse only (`@media (hover: hover)`): on a tablet, a tap no longer leaves a button dark,
  nor the empty background of Bootstrap.

## 0.23.0 (2026-11-08)

- The sky over the place of the site, for the channel, with the sky card: the evenings the International Space Station
  passes high (30° or more), lit and long enough (three minutes or more) to see it with the naked eye, one a week at most,
  with its time, where it appears and where it goes; the full moon, with the time it rises; and the nights of the great
  meteor showers of the hemisphere of the site. The station is worked out on the server with SGP4 from its elements,
  downloaded once a day (CelesTrak unless the site says another source); the Sun and the Moon, with the formulas of low
  precision of the Astronomical Almanac. Checked against the library sgp4 and against Skyfield.
- The page of the channel says the next full moon and the next good pass of the station.
- The times of the weather warnings, in the time zone of the site, whoever prepares them.

## 0.22.0 (2026-11-08)

- The official weather warnings of the place of the site, for the channel: from any source in the CAP format (an Atom or
  RSS feed, such as those of MeteoAlarm or the National Weather Service, or one alert), read every quarter of an hour. A
  warning is of the site by the name or the code of its area, or by the place of the site inside its outline; from the
  level the site says (moderate, severe or extreme). Warnings whose times touch go together in one post, under the most
  severe, with the times of each, the area, the source and its link; in the language of the site when the whole alert
  brings it. The severe and the extreme are urgent: their review comes at any hour. What the source no longer brings does
  not go if it is still waiting, and what it cancels is taken out of the channel too.
- The place of the site (latitude and longitude), on the page of the channel, for the warnings and for the sky.
- `api::channel()` and `api::channel_link()`: the channel as anyone may find it, with its link, its name and its members,
  for a QR on a screen.
- A post that whoever reviews skipped, or that could not go out, no longer comes back unchanged when its plugin posts it
  again with the same key: before, «No class tomorrow» could reach review again every hour after a «Skip».

## 0.21.1 (2026-11-08)

- The things to do on the dashboard carry `due`, the time of their deadline: for a post to review, when it goes out if it
  is said yes; for what stops the channel, now. They are sorted by it in each level, and what has none goes after. The
  key of the card is `local_oksigeniamarandu-channel`, unique across the site, as the block asks.

## 0.21.0 (2026-11-08)

- The card of the channel on the dashboard: `local_oksigeniamarandu_oksigenia_work($userid)` gives whoever may review the
  channel a door to its page, a line with its figures and what is waiting for them (each post to review, a channel that
  cannot post, a bot with a problem, posts that did not go out), urgent first. It is kept for a minute and forgotten as
  soon as a post changes.
- Whoever may review the channel (`local/oksigeniamarandu:channel`) without running the site opens its page too, sees what
  is waiting and decides it there; the settings stay for whoever runs the site.

## 0.20.0 (2026-11-08)

- The cards of the channel: Marandu draws each post as a still card and, with ffmpeg 6.1 or later, an animated one, from
  seven templates, with the colour of the theme and the name of the site unless the page of the channel says others.

## 0.19.0 (2026-11-08)

- The calendar of the channel: «This week» on Monday and «No class tomorrow» on the eve of a day without class, from an
  iCal or the events of the site. Measured links: UTM marks and, optionally, a shortener with the API of YOURLS.
  Animations as MP4.

## 0.18.1 (2026-11-08)

- The review says when a post really goes out, with the hours of the channel.

## 0.18.0 (2026-11-08)

- The channel of Telegram of the site: what goes by itself and what is reviewed first, in the chat of whoever reviews,
  in the hours of review; the announcements of the front page go by themselves.

## 0.17.0 (2026-11-08)

- Areas for the kinds of item of a plugin (`area`, last parameter of the API), and notices that follow another one
  (`'follows'`).

## 0.16.0 (2026-11-07)

- What people write of their own reaches the plugin of their code by the hook `message_received`, and a plugin answers
  with `api::send_text()`. A switch for the family records.

## 0.15.0 (2026-11-02)

- Questions with buttons: a plugin declares a notice with `'options'` and sends it with `api::ask()`. On WhatsApp, the
  answers are the quick replies of its template, or reply buttons inside the 24 hours; on Telegram, a button each. An
  answer counts only from the number or chat the question went to, is kept with the ids and times of both messages, and
  reaches the plugin with the hook `\local_oksigeniamarandu\hook\answer_received`, which can say what to answer.

## 0.14.2 (2026-11-02)

- The panel: who was already active and joins again no longer shows as a new sign-up (the log keeps it, as proof). The pill
  of the quiet hours and the limits is on the panel. «The latest» goes when nothing has failed, and that card fills its box.
  On a phone, the number next to «today» on the axis of the month gives way, so they do not overlap.

## 0.14.1 (2026-11-02)

- The clients of Telegram and WhatsApp load Moodle's class of requests themselves: it worked because other plugins happened
  to load it, and in a script without them it failed. Found with the first real card, sent from the command line.

## 0.14.0 (2026-11-02)

- `api::notify()` and `api::notify_child()` take a last argument, `array $rich`: on Telegram, the notice goes as a card (a
  rich message) with its title, image, list, text and the button inside. The image is a URL of the site: Marandu reads it
  and uploads it once for each bot, so it also works on a site Telegram cannot reach. If Telegram refuses the card, the
  text of the notice goes. Without it nothing changes, and WhatsApp ignores it.
- With `local_oksigeniafamily` 0.2.2: the code of a second student from the same chat of Telegram joins the adult the chat
  already stands for, instead of creating another one.

## 0.13.6 (2026-11-02)

- An urgent notice, by its plugin or by the site, and one that each person asks for, neither stop at the daily limit nor
  count towards it: a family that asked for three menus still hears at once that a dish changed. The page of the limits
  says so.
- With `local_oksigeniafamily` 0.2.1: WhatsApp vouches for the number that writes a student's code, so it goes to the
  adult who has that number instead of creating another one each time. A number only typed on its claim page stands for
  nobody until the school confirms it.
- The daily check of the family records no longer drops what joined with the adult's own code (`api::adult_channels()`)
  when the records have another number, or none. It stays until the adult leaves.

## 0.13.5 (2026-11-02)

- On Telegram, a notice of several lines goes with its first line in bold. WhatsApp does not change.

## 0.13.4 (2026-11-02)

- A plugin can declare a notice with `'askedfor' => true`: each person asks for it at a time they choose, so the quiet
  hours do not hold it back. It is not urgent, so it keeps the choice of notices without sound. The page of the limits
  says which ones are.
- `api::notices_on()`: whether a plugin has any notice switched on for a channel, so that it does not offer a channel
  by which nothing would reach the person.

## 0.13.3 (2026-11-02)

- The texts speak of people, not of families, wherever the notices can be for anybody: an academy or a company fits too.
  The family records keep their name where they are the subject.

## 0.13.2 (2026-11-02)

- `api::item_channels()`: where an item of a plugin (a family, for example) gets the notices, and the links to join
  the channels still to join.

## 0.13.1 (2026-11-01)

- The icon of Oksigenia Marandu, by the house: "the centre notifies", a speech bubble with a roof and a bell.

## 0.13.0 (2026-10-31)

- "Quiet hours and limits", a page of its own, for every channel; the money of the month, only with WhatsApp. A site
  that never set them gets those the wizard proposes: no notice at night or at the weekend, three a day at most.
- Fix: the notices of step 4 of the wizard and the urgent ones of step 5 never saved (Moodle drops the keys of a form
  array that have a slash). Fix: the upgrade of 0.11.0 shipped without its step.

## 0.12.0 (2026-10-31)

- Telegram: "Share my number", to join one's family without a code, when the site has the family records; the number
  is only compared, never kept.
- Fix: the daily check of the family records dropped the family links of every Telegram chat.

## 0.11.0 to 0.11.3 (2026-10-31)

- The panel with more life, from the mock-up of the house: the state with its scene and each channel; the way to the
  first notice on a brand-new site, and the firsts celebrated once; today, the month day by day and each notice, by
  channel; what WhatsApp costs, apart. Today ends with the last notice that went out.
- Each channel has its own notices switched on, on a page of its own, "Which notices go out".
- The way back to the panel from the wizard and the page of Telegram; room under the header; WhatsApp answers in the
  24-hour window are free only up to 1,000 a month.

## 0.10.0 (2026-10-31)

- The menu of the bot of Telegram, in each language of the site: help, whom the notices are about, their language,
  without sound except the urgent ones, and leaving. The bot answers at once, in the reply to the webhook.

## 0.9.0 and 0.9.1 (2026-10-31)

- The page of Telegram in three moments, from the mock-up of the house, and changing the bot: a new token of the same
  bot keeps everyone; another bot asks first and can tell the people of the old one where to go.
- The list of numbers and chats can show one channel; the panel title names the channels the site has.

## 0.8.1 (2026-10-31)

- The page of Telegram, from the reread by design: the steps to make the bot numbered, with the link to @BotFather and
  a button to copy /newbot; the note on privacy before connecting; the form of the token checked as it is pasted; the
  steps that come after. The Telegram pill of the panel has its own drawing, a paper plane.

## 0.8.0 (2026-10-31)

- Telegram, the second channel, with the bot of each site:
  - A page connects the bot with its token: the plugin checks it with Telegram and tells it where the webhook is, with
    a secret it sends back. Whoever sets it up joins from their phone and sends themselves a test message.
  - People join by opening the bot with its link and a code (`t.me/<bot>?start=<code>`), the same as ALTA on
    WhatsApp, also with a student's code of the family records. «/stop», the opt-out word or blocking the bot opts out.
  - The same queue, quiet hours and limit a day: a notice goes as its text, with its link as a button. It is free, with
    no templates and no 24-hour window.
  - Each channel stops apart: a token that Telegram no longer takes stops Telegram, and WhatsApp goes on.
  - The panel and the list show Telegram: its stop, its line in the month and the people who blocked the bot.
- For a screen where a person chooses where to get the notices: `api::channels()`, `join_url()`, `user_channels()`,
  `adult_channels()` and `user_joined()`.

## 0.7.0 (2026-10-31)

- The family records of Oksigenia Family (`local_oksigeniafamily`), when the site has them, and nothing changes
  without them:
  - ALTA with a student's code of the records joins the number to the student's family; ALTA alone, from the number
    the school has for an adult, joins it to that adult. Being in the records never sends anything: only writing does.
  - `api::notify_child()` sends a notice about a student to the numbers of the student's family.
  - When an adult leaves the records or their phone changes, the old number stops standing for them at once, and a
    daily task checks it again.
- `api::unlink()`, for a plugin to stop a number standing for one of its items or users.
- A number that writes too many wrong codes waits a quarter of an hour; it counts by number, since on WhatsApp
  everything arrives from the addresses of Meta.
- A code may come in two halves, as a letter prints it: «ALTA K7M2 Q9XA».
- The name is Oksigenia Marandu, without the channel.

## 0.6.1 (2026-10-24)

- The reread of the panel by design: the state in bold, no underline on the links of the header in any mode, one or
  many in the counts of people («1 pendiente», «9 pendientes»), and the reason of an opt-out in lower case after the
  colon.

## 0.6.0 (2026-10-24)

- The panel, the first page of the plugin: whether the notices go out and, if not, the one thing to do (a new token,
  the restriction or the payment in Meta, the limit of the month); today, from sent to read, and what waits and why;
  the month against the limit, at this pace; what failed, with the reason in plain words; who joined or left, and how;
  and how many notices of each kind went out.
- The list of numbers: search by a part of the number or by name, filters by status with their counts, twenty at a
  time, one card per number on a phone, and opting a number out in its own row, with the reason.
- Each plugin can say what it is about and what its items are, in its own words (`marandu:label`, `marandu:item`),
  for the panel and the list.
- A notice that fails keeps the error code of Meta, for the panel to tell why; the page where a family joins no longer
  breaks if the plugin that asked for the code has been uninstalled.

## 0.5.0 (2026-10-24)

- The queue tries again after errors that pass (Meta busy, too many messages, the network): after 1, 5, 15 and 60
  minutes, and then the notice has failed.
- A problem of the account (an expired token, permissions, a restricted account, payment) stops the queue without
  spending its notices: the wizard and the list of numbers say so, whom the site said gets an email once a day, and
  the queue goes on by itself when the account works again.
- When Meta says the 24 hours after the family wrote have passed, the notice goes with its template; a template Meta
  pauses or disables stops being used, and its notices wait.
- What Meta says of the templates, as its webhooks write it: regional languages with a hyphen (es-MX), templates that
  come back (reinstated) or are deleted, the category of each status, and a change of category announced a day
  before. The example of the button is the end of its link, as Meta asks.
- The list of numbers can opt a number out when a family asks the site; it stays in the record of consent, with who
  did it.
- The wizard and the page where a family joins take their colours from the theme, so they follow the light and dark
  modes of Moodle 5.3; the QR code stays dark on white.
- The default version of the Graph API is v26.0; sites that kept the old default move to it.

## 0.4.1 (2026-10-24)

- Wizard: on a phone, the progress keeps the same right margin as the content.
- Wizard: the test number is shown as the person wrote it, in the test step and in the summary.

## 0.4.0 (2026-10-24)

- Notices: each plugin declares its own in its lib.php, with their texts in its language packs; Marandu brings a
  general one («you have a new notice from the site», with a button to read it).
- Wizard step 3: the texts go to Meta for review as utility templates, one per notice, with a button to the site; the
  wizard shows what Meta says (in review, approved, rejected and why, moved to marketing), from the webhook or on
  request.
- Wizard step 4: which notices go out by WhatsApp, with what they would cost a month.
- Wizard step 5: the limits as sentences: spending a month (and who is told when it is reached), notices a day for
  each family, quiet hours and days, and the notices that are urgent.
- The queue: `api::notify()` queues a notice for everyone who joined for an item or a user; a task sends it when its
  template is approved, outside the quiet hours and within the limits. Inside the 24 hours after a family wrote, it
  goes as plain text, which is free. Delivered, read and failed come back from the webhook, and the button of each
  notice goes through the site.

## 0.3.2 (2026-10-22)

- Wizard, step 1: each detail of the second part in one row, shorter texts and a wider column for the fields, so that
  the main button stays in view on a small laptop screen; the header row breaks whenever the title does not fit beside
  the progress.

## 0.3.1 (2026-10-22)

- Wizard: the title of the step is the heading of the page and the progress sits beside it, without the admin search;
  on a narrow screen the drawing of Meta folds before the fields, and long addresses no longer push the page wider
  than the phone. The drawing shows again which token not to use.
- Family page: one centred column on a computer too, a smaller QR code without a gap below, «Save the number» on one
  line, and an emblem for a link that does not work.

## 0.3.0 (2026-10-22)

- A set-up wizard instead of the plain settings: connect the account (checked with Meta, which answers with the number
  and the name of the site), let Meta reach the site (callback URL and verify token to copy, the app secret, and a
  check that Meta has called), and send yourself a test message that shows when it is sent, delivered and answered.
- The private page where a family joins, on the phone and without a Moodle account: it opens WhatsApp with the message
  already written, shows it as a QR code on a computer, changes by itself once the message arrives, and then offers
  the number of the site as a contact and the way to leave.
- `api::signup_url()` for that page, and the callback `<component>_oksigeniamarandu_label()` so that a plugin names
  whom a code stands for.
- Spanish texts for families, addressed as «tú».

## 0.2.0 (2026-10-22)

- Numbers and their consent: a number receives nothing until it opts in, and every opt-in and opt-out is kept as
  proof.
- Joining and leaving by WhatsApp: writing the opt-in word (ALTA or JOIN by default), with or without a code, or the
  opt-out word (BAJA or STOP). The words can be changed; case and accents do not matter. Each one gets a reply.
- The webhook Meta calls, checked with the verify token and the signature of the app secret.
- An API for other plugins: a code and a link that opens WhatsApp with the opt-in word and the code written, so that a
  family or a user joins and gets linked to what the code stands for.
- A list of the numbers, their status and whom they stand for.
- Full privacy provider: the numbers of a user can be exported and deleted; WhatsApp is declared as an external
  location.

## 0.1.0 (2026-10-22)

- Base of the plugin for Moodle 4.5 to 5.3, with English and Spanish language packs.
- The WhatsApp account of the site: phone number ID, WhatsApp Business account ID, access token (stored encrypted)
  and Graph API version.
- A page to send a test message (an approved template) to the administrator's phone, with clear messages for the
  usual errors of Meta: expired token, phone not on the list of the test number, template that does not exist.
- Client of the WhatsApp Cloud API, tested with a fake that answers for Meta.
- Checks of every Oksigenia repository: moodle-plugin-ci on PostgreSQL and MariaDB, Gitleaks, and the commit-msg hook
  plus its CI job against AI signatures.
