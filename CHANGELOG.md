# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.15.5] - 2026-12-28

### Changed
- **A list of posts asks once about the state of its torrents.** Authors and moderators see under a post what the tracker did with its torrents. Until now every topic on the list asked for this separately, now one query serves the whole list. What people see is the same as before.

### For developers
- The five old migrations that delete settings nobody uses any more share one class. It says why going back does not bring those settings back.

## [2.15.4] - 2026-12-27

### Changed
- The question whether a search has to wait goes through Flarum's own request function, like every other question of this extension. Flarum adds the token against forged requests there, so a future change of that token will not break the limit of searches.

## [2.15.3] - 2026-12-27

### Changed
- **Opening the panel no longer searches all posts.** A torrent taken off the forum is looked for in the other posts once, in the background, right after its post is gone. The panel reads the stored answer.
- The number of torrents from deleted and hidden posts is now the same as the list below it. Those that another post still has are not counted.
- The forum never asks the tracker to take down a torrent that another topic still has.

After the update the panel may say for a moment that such torrents are being checked.

## [2.15.2] - 2026-12-27

### Changed
- The numbers next to the filters need fewer queries: the same total is counted once, not again for every filter that nobody has picked.
- The warning in the log about length limits that do not work is in English.
- The tools that build the scripts are up to date, `npm audit` reports nothing.
- `composer.json` also names Approval and Nicknames as extensions that this one works with when they are there.

## [2.15.1] - 2026-12-26

### Changed
- README: a button at the top leads to *Support the project*. It also says plainly that the SQLite database is only for the tests, and that the extension uses the database of your forum.
- Nothing in the code has changed.

## [2.15.0] - 2026-12-26

After the update run `php flarum migrate`, turn on the new filters in *More filters* and read the topics again: *Rebuild the index*, or `php flarum homepage-blocks:reindex`.

### Added
- **A filter by the number of seeders**, for example only topics that somebody shares now, and sorting by it. It needs Magnet Link 2.11 with the numbers on the list, and only people who can see magnets have it.
- **A filter by the video codec**, read from the title: H.265 (HEVC), H.264 (AVC), AV1, VP9, MPEG-4 and MPEG-2. The codec is also shown under the post and can be corrected.

### Changed
- *Correct* under a post looks like the values beside it and wraps together with them.

### Fixed
- When the data of a topic took two rows, the line between posts went through the second one.
- The icons on the tabs of the panel are in line with their names.

## [2.14.1] - 2026-12-26

### Fixed
- When a list was opened with filters in the address, or a page of a tag, a field could show another tag than the one in use. The list itself was right.

## [2.14.0] - 2026-12-26

Needs Flarum 2.1. After the update run `php flarum migrate`, `php flarum homepage-blocks:reindex` and `php flarum cache:clear`. If the limit of searches is on, clear its numbers in *Limits* to get the new, gentler ones.

### Added
- **Filters are in the address.** A list can be bookmarked, sent to someone or put in a menu, and a reload loses nothing.
- **Labels of the filters in use** above the list, with the number of topics found. Each one can be taken off with a click.
- **Separate lists for groups of tags**, for example Language, Source and Quality.
- Filters by quality, source and language read from the title.
- Saved views: signed-in people can keep up to 10 lists.
- An RSS feed of every list (off by default).
- On phones the filters open in a window with a *Show results* button.
- **A note in the editor when a pasted torrent already has a topic**, and under a repeated topic for moderators.
- Authors and moderators can correct the data read from a topic (off by default).
- Under a post its author and moderators see what the tracker did with its torrents.
- The permission *Torrents of this person go to the tracker* (members have it after the update).
- One e-mail and a warning on the dashboard when nothing gets through to the tracker for a day.
- *Ask to take it down* for torrents from deleted posts (tracker 1.104 or newer).
- `homepage-blocks:tracker-sync --scan` and `--describe`. A scan stopped in the panel can be resumed later.
- Orders by last activity, title and replies in the bar.

### Changed
- **The filters stay when you come back from a topic**, to the same topics and the same place. On pages of tags, in search results and among followed topics they add to what is there instead of replacing it.
- **The limit of searches stops bots, not people.** The same words are paid for once, the countdown is real, the search starts by itself, and only the fifth refusal in a minute blocks an address. New defaults: 40 points, 1 point every 3 seconds, 1 more for guests.
- Two letters are enough to search, one in Chinese, Japanese and Korean. The author is found by the display name too. “Today” starts at midnight of the reader.
- Statistics count only topics that are not hidden or private, and the page asks for them six times less often.
- On phones the blocks start folded, so the first topics are seen at once.
- The panel has five tabs, each with its own Save button. *Reset settings* resets every setting of the extension.
- *Hide the banner* no longer hides the name and description of a tag.
- The donation window is replaced by a link to the README.

### Fixed
- After coming back from a topic the bar showed filters that the list no longer had.
- The bar said “Creation date” while the list was sorted by the last activity.
- A space at the end of a title gave an empty list.
- A new installation lost both blocks after the first saving of settings.
- Labels of tags covered titles on phones, because this extension changed the layout of the whole list.
- iPhones enlarged the page after touching a field.
- Games, programs and music counted as movies, season packs as movies, and “Toy Story 3 700 MB” as 3.6 GB.
- Messages about a wrong range say what is wrong, and “1 000” with a space works.
- Headings, lists and fields work with the keyboard and with screen readers.
- A scan of a large forum no longer stops for good on one too large request.
- Descriptions refused for a passing reason are sent again.

### Security
- The key of the tracker is bound to the name of the tracker, is sent only over https, and cannot be drawn out with a test of another address.
- After an account is deleted or renamed, or a tag is closed to guests, the tracker no longer keeps the old name or text. The forum also checks this by itself once a day.
- Topics that guests have never seen are not sent at all.
- The limit of searches could be passed by with a minus sign or with a wide IPv6 range.

## [2.13.0] - 2026-10-27

- Descriptions carry the tags of the topic, only those the chosen readers can see.

## [2.12.3] - 2026-10-27

- 2.12.0 to 2.12.3: topics that guests can no longer see are withdrawn from the tracker, what could not be sent waits in a queue, descriptions can be sent for members only, and the panel shows the state of sending.

## [2.11.0] - 2026-10-26

- The tracker can keep copies of pictures from posts, if both sides agree. A button sends all descriptions again.

## [2.10.0] - 2026-10-26

- The first post can be sent to the tracker as the description of its torrents.

## [2.9.2] - 2026-10-21

- 2.9.0 to 2.9.2: saving a post no longer waits for the tracker, light filters cost no points, statistics have a time limit.

## [2.8.2] - 2026-10-14

- 2.8.0 to 2.8.2: the *More filters* panel, the type, orders by size and year, and the index of topics.

## [2.7.0] - 2026-10-13

- The style *Cards*, counts next to categories, and colours that follow the theme of the forum.

## [2.6.3] - 2026-08-19

- 2.6.0 to 2.6.3: magnets from posts are registered on the whitelist of the tracker.

## [2.5.1] - 2026-07-09

- 2.5.0 and 2.5.1: leechers in the statistics, and the limit of searches also on the server.

## [2.4.1] - 2026-07-07

- 2.4.0 and 2.4.1: random topics, own links and reCAPTCHA were removed. The statistics of the tracker are remembered for everyone.

Older versions are described in the history of the repository.
