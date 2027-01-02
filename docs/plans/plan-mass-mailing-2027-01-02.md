# Plan: mass mailing with Brevo (2027-01-02)

Goal: admins send an invitation to the mailing list from the website, and write other emails in a web editor with the club's fonts, colours and footer. People can sign up and unsubscribe on their own.

**Status: proposed**, nothing built. Starts after [the move to kstzochar.sk](plan-domain-move-2027-01-02.md).

Today: about 200 recipients and 4 to 5 mass emails a month, sent by hand from an ordinary mailbox. Most recipients are club members; the others asked for the emails.

## Decisions

- **Brevo** holds the list, sends, and handles unsubscribing. Its free plan is reported to send 300 emails a day, with Brevo's logo. Its price page couldn't be read, so check this when signing up. Others: Ecomail's free plan ends at 200 contacts, Mailchimp's is too small, MailerLite seems to need a higher plan for our own design. Sender is the fallback.
- The sender is an address on `kstzochar.sk` that accepts replies, such as `pozvanky@kstzochar.sk`.
- An admin always confirms; nothing is sent just because an invitation was published.
- The site stores no subscriber. It keeps only which invitation was sent, and when.
- Brevo is called with the installed `symfony/http-client`; it needs few requests.

## Step 1: account and domain (owner)

Open. Exact instructions come with this step.

1. Create the Brevo account and check the free plan's limits.
2. Create the sender's mailbox.
3. Authenticate `kstzochar.sk` in Brevo: add its ownership, DKIM and DMARC records to the DNS. Without them, mail providers may reject or junk the emails. Start DMARC with `p=none`.
4. Import the addresses into one list, without those that no longer work.
5. Create an API key and put `BREVO_API_KEY`, `BREVO_LIST_ID` and `BREVO_SENDER` in production's `.env.local`, never in the repository. Brevo can block unknown servers: authorise the hosting's address.

## Step 2: sending an invitation (one pull request)

Open.

- A button "Poslať e-mailom" on a published invitation, for admins. Without `BREVO_API_KEY` it isn't shown.
- Its page shows the email as it will look, with the subject and an optional introduction to edit, the number of recipients, and two buttons: "Poslať skúšobný e-mail" and "Poslať všetkým", which asks for confirmation.
- The email holds the date, meeting place, departure and return, the full text, and a link to the invitation. Its styles are written inline, its links and images are absolute, and it has an unsubscribe link and the club's footer.
- A migration adds the Brevo campaign's id and the time of sending to `event_invitation`.
- **Never twice:** the campaign's id is saved before sending, and the row is locked while sending. When Brevo doesn't answer, the page asks it for the campaign's state instead of sending again.
- After sending, the page shows when it was sent. A correction is a new email, written in Brevo.
- Errors are shown in Slovak: a used-up daily limit, a wrong key, Brevo not answering.
- Tests use a fake Brevo; no test sends anything. Access goes into `AdminAccessTest` and `taskfiles/smoke-routes`.

## Step 3: template for other emails

Open. A template in Brevo's own editor with the same colours, fonts, logo and footer, and a short guide in Slovak: new email, pick the template, write, send a test, send. Built in the owner's account, so it needs their cooperation.

## Step 4: starting (owner)

Open.

1. Announce the new sender from the address used until now, and ask people to add it to their contacts.
2. Send the first email from Brevo in groups of about 50 a day, active members first. It says that the club now uses Brevo and how to unsubscribe.
3. Then send the next invitation from the website to everyone.
4. Watch undelivered emails and complaints in Brevo for the first month.

## Step 5: sign-up form on the website (one pull request)

Open, can follow later.

- A form with one field on the invitations page and the home page. Brevo sends a confirmation email, and only clicking its link adds the address.
- The answer is the same whether or not the address is on the list, so nobody can find out who is subscribed.
- Against robots: a hidden field and a limit per visitor, no CAPTCHA.
- A page on personal data: what is stored, that Brevo processes it, how to unsubscribe. The owner approves its text. A short version is needed by step 4.

## To check with the real account

- Whether test emails go only to addresses that are already contacts.
- Whether an email that the site created can be changed in Brevo's visual editor.
- What the confirmation does for someone who unsubscribed earlier.
- Whether tracking of opens and clicks can be turned off.

## Questions for the owner

1. Should the email hold the invitation's full text (proposed), or a summary with a link?
2. Which sender address and name?
3. Should opens and clicks be tracked? Proposed: no, if Brevo allows it.
