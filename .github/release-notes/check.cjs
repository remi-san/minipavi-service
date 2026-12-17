'use strict';

/**
 * Checks that release-please will list a pull request's changes once each, and every
 * breaking change whole, in the release notes, by parsing them with release-please itself
 * (the version the release workflow runs, see .github/workflows/release-notes.yml).
 *
 * Usage: node check.cjs <release-please package directory> <commit range>
 *
 * With PR_NUMBER and PR_TITLE (and PR_HEAD, PR_AUTHOR, PR_BODY) set, it also checks the PR:
 * its merge commit, as GitHub writes it ("Merge pull request #<n> from <head>", then the PR's
 * title), unless Dependabot or release-please opened it, and its body.
 *
 * It fails when:
 * - a BREAKING CHANGE footer, as written (up to a blank line, another footer, or a trailer
 *   such as Refs #12 or Co-Authored-By:), isn't whole among the notes release-please reads
 *   from its commit: a wrapped line starting with a word and a colon (Screen::of()) starts
 *   a new footer for it, and a commit keeps a single breaking change;
 * - a commit gives the notes another entry than its own subject: a paragraph of its body
 *   starting like a Karma subject (fix: ...) is read as a commit of its own;
 * - the PR's title, in its merge commit, reads as a commit: the notes would list the PR's
 *   change a second time (or, for a type they hide today, as soon as they show it). Not for
 *   Dependabot's PRs, titled with their commit's chore(ci) subject (.github/dependabot.yml),
 *   nor for release-please's release PR, titled chore(<branch>): release <version> by
 *   release-please: the notes hide both, and neither title can be changed, so they would
 *   all fail, for nothing to gain. The release PR is told by its author and its branch
 *   together, so that neither another bot's PR nor someone's PR from that branch skips it;
 * - the PR's body holds BEGIN_COMMIT_OVERRIDE, even quoted: release-please would read what
 *   follows it (up to END_COMMIT_OVERRIDE, or the end of the body) instead of each of the
 *   PR's commits, and of its merge commit, listing its entries once for each.
 */

const {execFileSync} = require('node:child_process');
const path = require('node:path');

const [releasePleaseDir, range] = process.argv.slice(2);
if (!releasePleaseDir || !range) {
    console.error('Usage: node check.cjs <release-please package directory> <commit range>');
    process.exit(2);
}

const {parseConventionalCommits} = require(path.resolve(releasePleaseDir, 'build/src/commit'));
const config = require(path.resolve(__dirname, '../../release-please-config.json'));

const silent = {error() {}, warn() {}, info() {}, debug() {}, trace() {}};
const shownTypes = new Set(config['changelog-sections'].filter(section => !section.hidden).map(section => section.type));
const DEPENDABOT = 'dependabot[bot]';
const RELEASE_PLEASE = 'github-actions[bot]';
const RELEASE_BRANCH = /^release-please--branches--/;

const FOOTER_START = /^BREAKING[ -]CHANGE: /;
const TRAILER = /^((Refs|Closes|Fixes|Resolves)\s+#\d|(Co-Authored-By|Signed-off-by|Claude-Session|Release-As):)/i;

let failures = 0;

/**
 * Reports a failure, as a GitHub annotation and in the log.
 *
 * @param {string} title What fails
 * @param {string} message Why, and what to do
 */
function fail(title, message) {
    failures++;
    console.log(`::error title=${title}::${message.replaceAll('%', '%25').replaceAll('\n', '%0A')}`);
}

/**
 * @param {string} text
 * @returns {string} The text, its whitespace runs as single spaces
 */
function normalized(text) {
    return text.replace(/\s+/g, ' ').trim();
}

/**
 * The BREAKING CHANGE footers of a commit message, as written.
 *
 * @param {string} message
 * @returns {string[]}
 */
function footers(message) {
    const found = [];
    let current = null;
    for (const line of message.split('\n')) {
        if (FOOTER_START.test(line)) {
            current = [line.replace(FOOTER_START, '')];
            found.push(current);
        } else if (current && (line.trim() === '' || TRAILER.test(line))) {
            current = null;
        } else if (current) {
            current.push(line);
        }
    }

    return found.map(lines => normalized(lines.join(' ')));
}

/**
 * The entries release-please gives the notes for a commit message: those of a type the
 * notes show, and those carrying a breaking change.
 *
 * @param {string} message
 * @returns {object[]} release-please's conventional commits
 */
function entries(message) {
    return parseConventionalCommits([{sha: 'HEAD', message, files: []}], silent).filter(
        commit => shownTypes.has(commit.type) || commit.breaking,
    );
}

/**
 * Why the PR's title isn't checked, if it isn't: the PRs whose title is written by a bot,
 * with a subject of a type the notes hide.
 *
 * @param {string} author The login of the PR's author
 * @param {string} head The PR's head label, <owner>:<branch>
 * @returns {string|null} The reason, or null when the title is checked
 */
function titleNotChecked(author, head) {
    if (author === DEPENDABOT) {
        return `${DEPENDABOT} titles its PRs with their commit's subject, of a type the notes hide.`;
    }
    const branch = head.slice(head.indexOf(':') + 1);
    if (author === RELEASE_PLEASE && RELEASE_BRANCH.test(branch)) {
        return "it is release-please's release PR, which release-please titles with a subject of a type the notes hide.";
    }

    return null;
}

const log = execFileSync('git', ['log', '--no-merges', '--format=%H%x00%B%x01', range], {encoding: 'utf8', maxBuffer: 1 << 30});
const commits = log
    .split('\x01')
    .map(entry => entry.replace(/^\n/, ''))
    .filter(entry => entry !== '')
    .map(entry => {
        const [sha, message] = entry.split('\x00');
        return {sha, message: message.replace(/\n+$/, '')};
    });

for (const {sha, message} of commits) {
    const subject = message.split('\n')[0];
    const short = `${sha.slice(0, 7)} ${subject}`;
    const read = parseConventionalCommits([{sha, message, files: []}], silent);
    const notes = read.flatMap(commit => commit.notes.filter(note => note.title === 'BREAKING CHANGE').map(note => normalized(note.text)));

    for (const footer of footers(message)) {
        if (notes.includes(footer)) {
            continue;
        }
        const cut = notes.find(note => note !== '' && footer.startsWith(note));
        fail(
            'Breaking change not listed whole',
            `${short}\nIts footer: ${footer}\n` +
                (cut
                    ? `The release notes would only say: ${cut}\nA wrapped line of the footer starts with a word and a colon: rewrap it so that none does.`
                    : `The release notes would leave it out (they keep: ${notes.length ? notes.join(' | ') : 'none'}). ` +
                      'Give the commit a single BREAKING CHANGE footer, in its own paragraph after the body.'),
        );
    }

    const others = entries(message).filter(commit => commit.message !== subject);
    for (const other of others) {
        fail(
            'Change listed twice',
            `${short}\nThe release notes would also list "${other.message}" for it: a paragraph of its body starts like a Karma subject. Reword that paragraph.`,
        );
    }
}

let checked = `${commits.length} commit(s) checked`;
if (process.env.PR_NUMBER && (process.env.PR_BODY ?? '').includes('BEGIN_COMMIT_OVERRIDE')) {
    checked += ', and the PR body';
    fail(
        'Commit override in the PR body',
        'release-please would read the BEGIN_COMMIT_OVERRIDE section of the PR body instead of each of its commits, and of its merge commit, ' +
            'and list its entries once for each: reword the commits on the branch instead, and take the section out of the body.',
    );
}

const notChecked = titleNotChecked(process.env.PR_AUTHOR ?? '', process.env.PR_HEAD ?? '');
if (process.env.PR_NUMBER && notChecked) {
    console.log(`The PR title isn't checked: ${notChecked}`);
} else if (process.env.PR_NUMBER) {
    checked += ', and the PR title';
    const title = process.env.PR_TITLE ?? '';
    const merge = `Merge pull request #${process.env.PR_NUMBER} from ${process.env.PR_HEAD ?? 'branch'}\n\n${title}`;
    for (const entry of parseConventionalCommits([{sha: 'HEAD', message: merge, files: []}], silent)) {
        fail(
            'PR title read as a commit',
            `The merge commit of this PR would give release-please a "${entry.message}" commit, beside the PR's own: ` +
                'give the PR a title that isn\'t a Karma subject, the issue first: "#<issue>: <subject>".',
        );
    }
}

console.log(`${checked}: ${failures === 0 ? 'nothing lost or listed twice' : `${failures} failure(s)`}.`);
process.exit(failures === 0 ? 0 : 1);
