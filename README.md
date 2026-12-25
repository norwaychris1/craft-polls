# Polls for Craft CMS

Polls adds a poll element to Craft 5: one question, 2 to 10 answers, one answer or several, open and close dates, and a setting for when results show. Votes are stored as counts. A repeat vote is stopped with a keyed hash of a random browser token. No IP address, user id or user agent is kept.

Polls 1.0.0 has the poll element, the Twig output, the vote action, results with a CSV export in the control panel, and GraphQL.

## Requirements

Craft CMS 5.0 or later, PHP 8.2 or later.

## Install

```
composer require urgesta/craft-polls
php craft plugin/install urgesta-polls
```

## Make a poll

Open Polls in the control panel and choose New poll. Fill in:

- Question.
- Answers, one per line, 2 to 10. A repeated line is dropped.
- Choice: one answer, or several.
- Show results: always, after the visitor has voted (or the poll has closed), after the poll has closed, or never on the site.
- Opens and Closes: both optional. A poll with no dates is always open.

Editing the answers later keeps the votes of a line you leave unchanged. A line you change is a new answer with 0 votes, and an answer you remove takes its votes with it.

## Show a poll

The quickest way:

```twig
{% set poll = craft.polls.poll(12) %}
{{ craft.polls.render(poll) }}
```

That prints plain HTML (a form, or the results, or both) with no styles and no script. Style the classes that start with `urgesta-poll`.

The form uses real radio buttons for a one answer poll and checkboxes for a several answers poll, each with its own label, inside a fieldset with a legend. Results are a list with the numbers written in text ("Red: 3 votes, 75%") and a `progress` bar for each answer, so nothing depends on colour or on the bar. Messages (a refused vote, for example) print in an area with `role="status"`.

Without JavaScript the form posts to the page, the vote is counted and the visitor lands back on the same page. A refused vote also lands back on the page, with the reason in the status area. To vote without a reload, ask for the small script (about 70 lines, no library, no outside call):

```twig
{{ craft.polls.render(poll, { ajax: true }) }}
```

The script posts the form with `fetch`, then replaces the form with a thank you and, if the results setting allows, the results. If the script fails to run, the plain form still works.

To build your own markup, use the state:

```twig
{% set state = craft.polls.state(poll) %}
{% if state.open and not state.hasVoted %}
  <form method="post">
    {{ csrfInput() }}
    {{ actionInput('urgesta-polls/vote/cast') }}
    {{ redirectInput(craft.app.request.url) }}
    <input type="hidden" name="pollId" value="{{ poll.id }}">
    {% for answer in state.answers %}
      <label><input type="radio" name="answers[]" value="{{ answer.id }}"> {{ answer.label }}</label>
    {% endfor %}
    <button>Vote</button>
  </form>
{% endif %}

{% if state.canSeeResults %}
  {% for answer in state.answers %}{{ answer.label }}: {{ answer.votes }} ({{ answer.percent }}%){% endfor %}
{% endif %}
```

When the results setting does not allow this visitor to see the numbers, `state.answers` has the labels only: `votes` and `percent` are empty. Use radio buttons for a one answer poll and checkboxes for a several answers poll. The form can also be posted with Ajax; send `Accept: application/json` and the reply is JSON: `message`, `pollId` and, when this visitor may see results, `results` with the answers, `totalVotes` and `voters`. A refused vote is a 400 with a `message`.

## Results and CSV in the control panel

Open a poll in Polls. Under the form, "Results so far" shows each answer with its votes, its share and a bar, and the number of browsers that voted. "Download counts as CSV" saves the same counts: the question, then one row per answer (answer, votes, percent of votes), the total of votes and the number of voters. Counts only, nothing about any visitor. A cell that begins with `=`, `+`, `-` or `@` gets an apostrophe in front so a spreadsheet does not run it as a formula. Only users with the `urgesta-polls:manage` permission (and "Access Polls", see Config) can open the page or the file.

## GraphQL

In Settings, GraphQL, Schemas, tick "View polls and their results" for a schema. Then:

```graphql
{
  urgestaPolls(limit: 10) {
    id
    question
    selectionMode
    open
    closed
    canSeeResults
    voters
    answers { id label votes percent }
  }
}
```

`id` gives one poll. A GraphQL request has no voter, so it follows the results setting as a visitor who has not voted: counts show for "Always", and for "After the visitor has voted" or "After the poll has closed" once the poll has closed. For "Never", or while the poll is still open, `votes`, `percent` and `voters` are null (not zero) and the labels still show. There is no mutation: voting goes through the action above.

## What is stored

- The poll itself and its answers, with one vote count per answer.
- One row per poll and browser: the poll id and a keyed hash (HMAC-SHA256, with your site's security key) of a random token that the browser keeps in a cookie called `urgesta_polls_voter`. The hash cannot be turned back into the cookie and differs for each poll.

No IP address, no user id, no user agent, and nothing is sent to an outside server.

## Limits

- A cookie stops a repeat vote from the same browser. A visitor who clears cookies or switches browser can vote again. Polls does not try to tell people apart, because that would need personal data.
- The cookie is a functional cookie that holds a random value. Check what your own site's cookie rules say about it.
- In a several answers poll, the total of the answer votes is higher than the number of voters. The voter count is shown separately.
- If a page with a poll is served from a static page cache, the form's security token can go stale. Load the poll form uncached, or use Ajax.

## Config

Control panel permissions: `urgesta-polls:manage` (create, edit, delete and export polls) and Craft's own "Access Polls" (the menu item and the pages behind it). A user who is not an admin needs both ticked in their user group. With only the first, the Polls pages answer 403 Forbidden. Admins have both.
