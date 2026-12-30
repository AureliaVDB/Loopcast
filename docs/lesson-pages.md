# Lesson pages and the lesson writer

Each lesson page shows a description for customers, the chapters in order and the tools shown, with their version. Content staff can type these by hand, or let the lesson writer draft them from the lesson script.

## How it works

1. In `/admin` > Courses, open a course. In the lessons list, press **Write page from script** on a lesson.
2. Upload the script (`.docx`, `.txt` or `.md`, the SHOW / SAY / DO format), or paste it.
3. Press **Next**. A few seconds later the next step shows a draft of:
   - **what the lesson shows**: 2 or 3 sentences for staff and the social post drafts;
   - **the description** for customers;
   - **the chapters**, one per line, in the order they happen;
   - **the tools shown**. A version is only filled in when the script names one; otherwise you add the version you used.
4. Change what is not right and press **Save**. By default marketing also gets new social post drafts from the new summary (workflow 4); drafts they edited or posted stay.

The customer sees the description, "In this lesson" with the chapters, and "Tools shown" under the video. The website search now also looks in a lesson's summary and description, so "which video explains error workflows?" finds the lesson, not only its title.

The same fields are in the normal lesson form, so they can be changed later without the writer.

**Before and after.** The handbook's video checklist has about an hour of work per new video. The description and the chapters take about 20–25 minutes of it, twice a week. With the writer that is about 5 minutes of checking per lesson: about **0.7 h a week** saved **[A]**. It also fixes a gap the handbook mentions: there was no record of which video shows which tool version. Now each lesson has one, and a search on "n8n 1.82" lists the lessons to re-record when a tool changes.

## Why AI here

A script is free text: notes on what is on screen, what the teacher says, half sentences. Turning that into a readable description and a clean chapter list is a writing task. A template can only copy lines.

**Decision:** Sonnet (the larger model), not Haiku. **Why:** this is writing for customers, done twice a week, by a person who waits a few seconds. Quality matters more than the fraction of a cent.

## Guard rails

- **No personal data.** The input is our own script, written by staff: the course and lesson title and the script text. No customer data, and no tools the model could call.
- **The script is data.** The prompt says so, and the model has nothing it could do even if a script tried to give it instructions.
- **Checked output.** The answer must be the expected JSON: a summary, a description, at least one chapter, every field within its length and without links. Anything else, an error, or the daily AI limit gives the fallback below.
- **No guessed versions.** The model is told to name a version only when the script does. The form asks staff to add the version they used.
- **A person saves.** Nothing changes on the lesson until content staff press Save in the check step.
- **The file is not kept.** The upload is read once in memory. A `.docx` is read as a zip without an XML parser, so a crafted file can't make the server load outside files (XXE); a document that would unpack to more than 10 MB is refused.

## How it fails

| What | Then |
|---|---|
| AI off (`AI_DRIVER=fake`), down, too slow, or the daily limit reached | The draft is filled from the script itself: the SAY lines become the summary, the DO lines the chapters. A yellow note says so. Staff edit and save as usual. |
| The model writes a link, an empty field or no JSON | The same fallback |
| A file that is not a script (a PDF, a broken `.docx`, an empty file) | A red message says why; nothing is sent to the AI |
| Staff leave the page in the check step | Nothing is saved |

## Cost

One Sonnet call per lesson. Measured on the lesson 4 script: about 600 input and 400 output tokens, **about half a cent**. A long script (4,000 tokens) costs about 1.5 cents. At two lessons a week, well under €2 a year.

## Tested live

The real lesson 4 script from the old Dropbox (`n8n error handling - lesson 4 script.docx`), uploaded as it is:

- one call to Sonnet, 3.9 seconds, the page written by AI (not the fallback);
- a summary and a customer description that only use what the script says (the error workflow, the alert fields, "one error workflow for all production workflows");
- 8 chapters in the order of the script, from "why the workflow fails silently" to "next lesson: retries";
- tools "n8n, Error Trigger node, Slack, HTTP node": no version, because the script names none;
- no links, about half a cent.

## Data

The script goes to Anthropic only with `AI_DRIVER=claude`. It holds no personal data. See the [GDPR register](gdpr-register.md#transfers-outside-the-eu).

## Tests

`tests/Feature/Content/LessonWriterTest.php`: reading `.docx` and text scripts and refusing other files, the prompt (larger model, no customer data, "never guess a version"), every fallback, the two-step action in the panel with a pasted and an uploaded script, the lesson page, and search on the description.
