# Homepage Blocks

![License](https://img.shields.io/badge/license-MIT-blue.svg) [![Latest Stable Version](https://img.shields.io/packagist/v/tryhackx/flarum-homepage-blocks.svg)](https://packagist.org/packages/tryhackx/flarum-homepage-blocks) [![Donate: XMR · BTC · ETH](https://img.shields.io/badge/donate-XMR%20%C2%B7%20BTC%20%C2%B7%20ETH-f26822.svg)](https://github.com/TryHackX/flarum-homepage-blocks#support-the-project)

A [Flarum](https://flarum.org) extension for forums that share releases: **a filter bar above the topic list**, tracker addresses and statistics on the front page, and, for those who run [tryhackx-tracker](https://github.com/TryHackX/tryhackx-tracker), sending torrents and their descriptions to it.

![The front page with the statistics and the filter bar](https://raw.githubusercontent.com/TryHackX/flarum-homepage-blocks/HEAD/assets/home.webp)

## Support the project

Homepage Blocks is free and open source under the MIT license, written and maintained in spare time. If it is useful to you, please consider a donation. Any amount helps. Thank you!

<table>
  <thead>
    <tr><th>Currency</th><th>Network</th></tr>
  </thead>
  <tbody>
    <tr><td><b>Monero</b> (XMR)</td><td>Monero</td></tr>
    <tr><td colspan="2"><code>45hvee4Jv7qeAm6SrBzXb9YVjb8DkHtFtFh7qkDMxS9zYX3NRi1dV27MtSdVC5X8T1YVoiG8XFiJkh4p9UncqWGxHi4tiwk</code></td></tr>
    <tr><td><b>Bitcoin</b> (BTC)</td><td>Bitcoin (on-chain)</td></tr>
    <tr><td colspan="2"><code>bc1qncavcek4kknpvykedxas8kxash9kdng990qed2</code></td></tr>
    <tr><td><b>Ethereum</b> (ETH)</td><td>Ethereum (mainnet)</td></tr>
    <tr><td colspan="2"><code>0xa3d38d5Cf202598dd782C611e9F43f342C967cF5</code></td></tr>
  </tbody>
</table>

Send each coin only over the network named beside it; a transfer made over a different network may
never arrive. The same addresses are on the home page of
[tracker.tryhackx.org](https://tracker.tryhackx.org/), so each one can be checked against a second
source before you send.

## What it does

**The filter bar**
- Search by title and author, choose tags from separate lists, say when a topic was added or rated, and pick one of up to 14 orders.
- Tags can be split into lists of your own, for example Language, Source and Quality, so that readers can ask for “horror, in Polish, 1080p”. Every choice shows how many topics it leaves.
- *More filters*: type (movies or series), quality, source, video codec, language, size, release year, running time, seasons, episodes, IMDb and Filmweb ratings, views, replies, ratings, seeders, magnet clicks and dates. Each one can be turned on by itself.
- Labels of the filters in use stand above the list. One click takes one of them off.
- Filters stay when you come back from a topic, and they are in the address, so a list can be bookmarked or sent to someone. Signed-in people can save up to 10 lists of their own.
- An RSS feed of every list (off by default). It shows what a guest can see, never a magnet link.
- On a phone the filters open in a window and the list changes once.

![Filters in use and the panel with more of them](https://raw.githubusercontent.com/TryHackX/flarum-homepage-blocks/HEAD/assets/filters.webp)

**Tracker and statistics**
- Addresses of your tracker with a button that copies them.
- Statistics of the forum, and of [OpenTracker](https://erdgeist.org/arts/software/opentracker/). The server asks the tracker once for everybody, nobody waits for its answer, and its address stays hidden.

**For authors and moderators**
- A pasted torrent that already has a topic is pointed out in the editor, before publishing. It does not stop anyone.
- Type, year, size, quality, codec and language are read from the title and the first post. Authors and moderators can correct them (off by default), and the correction stays.
- Own limits for the length of titles and posts.

**Sending to tryhackx-tracker** (off by default)
- Every magnet link from a post goes on the whitelist of the tracker. The permission *Torrents of this person go to the tracker* decides whose.
- The first post can go as the description of the torrent. A topic that readers can no longer see is taken back, and a deleted account leaves no name there.
- Under a post, its author and the moderators see whether the tracker works with the torrent, waits for approval or has rejected it.
- What could not be sent waits in a queue. When nothing gets through for a day, administrators get one e-mail.

![The administration panel](https://raw.githubusercontent.com/TryHackX/flarum-homepage-blocks/HEAD/assets/panel.webp)

## Requirements

- Flarum `^2.1`, PHP `^8.3`, `flarum/tags`
- For ratings: [Topic Rating](https://github.com/TryHackX/flarum-topic-rating). For magnet clicks: [Magnet Link](https://github.com/TryHackX/flarum-magnet-link). For views: [FoF Discussion Views](https://github.com/FriendsOfFlarum/discussion-views).
- For sending: tryhackx-tracker 1.81 or newer (1.104 to ask for a torrent to be taken down) and the `curl` extension of PHP. The [scheduler of Flarum](https://docs.flarum.org/2.x/console#schedule) should run every minute.

## Installation and updates

```sh
composer require tryhackx/flarum-homepage-blocks     # update: composer update tryhackx/flarum-homepage-blocks
php flarum migrate
php flarum cache:clear
```

Then turn the extension on. After turning on *More filters*, and after updates that change how posts are read, build the index once: *More filters → Rebuild the index*, or `php flarum homepage-blocks:reindex`.

## Settings worth knowing

| Setting | Default | What it does |
|---|---|---|
| Separate lists | None | Gives some tags lists of their own. The other tags stay in the two common lists. |
| On phones show the filters in a window | On | Turned off, the bar opens above the list in two columns. |
| “More filters” panel | Off | Reads the title and the first post of every topic into a small table. |
| How posts are read | Polish and English labels | The words that stand before the size, the year, the seasons and so on. |
| The forum asks the tracker at most every | 30 s | For statistics of the tracker. |
| Limit searches | Off | See below. |
| Send topics that can be seen by | Guests | Or members. The tracker then shows the descriptions to signed-in people only. |
| Let the tracker keep copies of the pictures | Off | Both sides have to agree. |

### The limit of searches

Searching in titles and authors, by SteamDB rating and by magnet clicks costs the database more than the rest, so it can cost points. An address starts with 40, a search costs 3 (a guest pays 1 more) and one point comes back every 3 seconds. The same words are paid for once in 10 minutes, whatever page, order or tag follows. When points run out, the reader sees a countdown and the search starts by itself. Five refusals in a minute block the address for a minute.

The limit counts the address PHP sees. Behind a proxy set `mod_remoteip` in Apache or `real_ip` in nginx, or everyone shares one address.

## Sending to the tracker

1. In the panel of the tracker create an API key: *Whitelist → API clients*. Add the address of the forum to `api_ban_exempt_ips` before the first test, because a wrong key blocks an address for 30 days.
2. In *Sending to the tracker* enter the address of the tracker (https) and the key, press *Save the secret*, test the connection and save.
3. Press *Register the magnets of the whole forum* for posts written before.

**What is sent.** Hashes and names of torrents, a link to the post and, if you turn descriptions on, the first post as it was written, its title, author, tags and the time of the last edit. Only posts that the chosen readers can see, never replies. Pictures are not sent, only their addresses.

**What stays.** Deleting a post takes its description back but does not take the torrent off the tracker. The panel lists such torrents for 30 days, with a button that asks the moderators of the tracker to take them down.

**The secret** is kept in the settings of the forum, bound to the name of the tracker, and is not given to any browser.

On servers with PHP-FPM, FrankenPHP or LiteSpeed the sending happens after the page is ready. On others it waits for the scheduler, and without it a post can take up to 3 seconds longer.

## Commands

| Command | |
|---|---|
| `php flarum homepage-blocks:reindex` | Reads every topic again. `--only-stale` reads only missing and old ones. |
| `php flarum homepage-blocks:tracker-sync` | Sends what waits in the queue. The scheduler runs it every minute. |
| `php flarum homepage-blocks:tracker-sync --scan` | Registers the magnets of the whole forum. |
| `php flarum homepage-blocks:tracker-sync --describe` | Sends all descriptions again. |

## For developers

The list accepts `filter[title]`, `filter[user]`, `filter[dateInterval]`, `filter[ratingInterval]`, `filter[mediaType]`, `filter[quality]`, `filter[mediaSource]`, `filter[videoCodec]`, `filter[mediaLanguage]`, `filter[hasMagnet]` and the ranges `filter[sizeRange]=1GB..20GB`, `yearRange`, `durationRange`, `seasonsRange`, `episodesRange`, `imdbRange`, `filmwebRange`, `ratingRange`, `ratingCountRange`, `steamRange`, `viewsRange`, `repliesRange`, `seedersRange`, `clicksRange`, `clicksTopRange`, and with dates `createdRange`, `activeRange`, `ratedRange`, `clickedRange`. The same names work in the address of the front page and of `/discussions.rss`. A filter works only while it is turned on in the panel.

`GET /api/tryhackx/homepage/facets` takes the same filters and answers with the number of topics for every choice.

This part is only for people who change the code. **The tests run on a throw-away database of their own (SQLite, unless you choose another one), never on the database of a forum.** An installed extension uses the database of your forum, and `php flarum migrate` makes its tables there.

```sh
composer install && composer test:setup && composer test
cd js && npm ci && npm test && npm run build
```

## License

[MIT](LICENSE)
