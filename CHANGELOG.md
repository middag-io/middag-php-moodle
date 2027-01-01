# Changelog

## [2.0.0-rc.41](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.40...v2.0.0-rc.41) (2027-01-01)


### Features

* **form:** the page reads the pattern of a condition with the v flag, as the server does ([bc77397](https://github.com/middag-io/middag-php-moodle/commit/bc77397c235492d106f0aa5625313f3c9ffcedf8))
* **form:** the page reads the pattern of a condition with the v flag, as the server does ([fdc984b](https://github.com/middag-io/middag-php-moodle/commit/fdc984bc1a0b6e5cb50d5a5a410c3bd1dec88be7))

## [2.0.0-rc.40](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.39...v2.0.0-rc.40) (2027-01-01)


### Bug Fixes

* **cache:** say when Moodle gave another store in place of one that is not ready ([94a3fc1](https://github.com/middag-io/middag-php-moodle/commit/94a3fc1873aef5d789483e554ef6c9a1622b1c9d))
* **cache:** say when the store of Moodle kept what was cleared ([d8ceda0](https://github.com/middag-io/middag-php-moodle/commit/d8ceda0539484aa401575f4c8693b7b213234178))

## [2.0.0-rc.39](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.38...v2.0.0-rc.39) (2026-12-31)


### ⚠ BREAKING CHANGES

* **deps:** middag-io/framework 2.0.0-rc.49 is the lowest version.
* **bus:** messenger:failed:retry with no terminal repeats nothing without --force.
* **inertia:** htmlBootstrap() has no $attr, and the closure of the framework receives the page, its JSON and the request.
* **schema:** $fields of dropIndex() is always needed, and an empty list is a MiddagPersistenceException.
* **config:** a general value fixed in config.php no longer locks an entity that has its own. UPGRADING.md has a script that lists the settings whose answer changes.
* email() of the message service has no $courseid; AbstractMoodleEntity::asStdClass() left, use toRecord(); dropIndex() on Moodle throws when no column is given.

### build

* **deps:** ask for the 2.0.0-rc.49 of the framework ([0bd4eb4](https://github.com/middag-io/middag-php-moodle/commit/0bd4eb40cbc6292c09d90b2fffa52473b9d271dd))


### Features

* **config:** let the value of an entity win over a general one that config.php fixes ([82e2353](https://github.com/middag-io/middag-php-moodle/commit/82e2353bba661cdcce71db74d48aa16eebfcfb36))
* **schema:** drop an index by its columns, and accept one that does not exist ([808baa1](https://github.com/middag-io/middag-php-moodle/commit/808baa113158f35eb58fa687c7871a3c1b6c9a8f))


### Bug Fixes

* **bus:** repeat no failed message when nobody confirmed it ([63f952c](https://github.com/middag-io/middag-php-moodle/commit/63f952c6f2eab00869f8ab0d6a0e0d562f4daf1d))
* **form:** say why a body is refused, and count a line break as the server does ([48396bf](https://github.com/middag-io/middag-php-moodle/commit/48396bfe0fe0493f1b0d6310c1c02153b5d9e312))
* **form:** show the tags of a record by their names, and draw every list as a list ([07ae9e6](https://github.com/middag-io/middag-php-moodle/commit/07ae9e6ba54ae1fa6eb17e2891df7ea9e23f3786))
* **privacy:** export a stored message whose reason to stay is not known ([612dfa0](https://github.com/middag-io/middag-php-moodle/commit/612dfa029889130b3de211d2965a836ba8f97d8a))
* **schema:** name the two indexes that Moodle cannot tell apart, and say what to do ([edd2808](https://github.com/middag-io/middag-php-moodle/commit/edd2808e52d4ac1277afaba34163549d92fcc5bc))
* **schema:** never drop the index over the same columns in another order ([16203ac](https://github.com/middag-io/middag-php-moodle/commit/16203aced157e8334b79eebfac5b6f06aa2bf3cc))
* **settings:** save the minutes of a time under their own key ([55067b7](https://github.com/middag-io/middag-php-moodle/commit/55067b709be368bcf1d294e511a837e6f99cec23))


### Refactoring

* **inertia:** take the unused attribute out of htmlBootstrap() ([262cd59](https://github.com/middag-io/middag-php-moodle/commit/262cd597c27e1efabf7c762771cc46ad6c819549))
* take out what the first plugin left and nothing uses ([3556128](https://github.com/middag-io/middag-php-moodle/commit/3556128a61b57592d0b76313705be4826ada7294))


### Documentation

* **api:** mark eight types as internal, and say what the public surface promises ([6b77c28](https://github.com/middag-io/middag-php-moodle/commit/6b77c2808210ca8e3e6d500d11aee01f851f9745))
* **api:** say which types are public and which are internal ([fa45a81](https://github.com/middag-io/middag-php-moodle/commit/fa45a818f83d94fdf4d65e39ba005e7fbf3ec49e))
* say that the update puts a saved time back to the default ([335cb4e](https://github.com/middag-io/middag-php-moodle/commit/335cb4e4d08c786e7b4c93b97f62f9ac271736c0))
* say which redirect a module uses ([23e9ca0](https://github.com/middag-io/middag-php-moodle/commit/23e9ca05d17687d8f6b9af7f6838284402323a39))
* **settings:** say the two names of an enum that give a key ([dbd3cf6](https://github.com/middag-io/middag-php-moodle/commit/dbd3cf65cb2caf9d62c1d28c17d9cf221bd605fe))

## [2.0.0-rc.38](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.37...v2.0.0-rc.38) (2026-12-30)


### Features

* **form:** apply the conditions of a field in the page that Moodle draws ([049875d](https://github.com/middag-io/middag-php-moodle/commit/049875db877ba7de76d0df33f7141f94f165a2bd))
* **http:** need the framework 2.0.0-rc.48 ([f291fad](https://github.com/middag-io/middag-php-moodle/commit/f291fadc1ba74b4bfd2d4f435ef545f2f69cefac))
* **http:** need the framework that keeps a notice for the page that shows it ([1226a17](https://github.com/middag-io/middag-php-moodle/commit/1226a17ac952bf2e8c851909a323676d5a2458e6))


### Bug Fixes

* **form:** accept the date, the duration and the tags of a Moodle form ([2068234](https://github.com/middag-io/middag-php-moodle/commit/2068234a1dd7224ae5ea49510e9b5bbe51a439d5))
* **form:** keep a year that Moodle does not offer, and never show an unreadable value as empty ([cf79984](https://github.com/middag-io/middag-php-moodle/commit/cf79984eb4a8449bae0da8cbba458e142795147b))
* **form:** keep what was typed when a hidden field cannot be read, and hide a calendar that loses the year ([4a19ceb](https://github.com/middag-io/middag-php-moodle/commit/4a19cebe73f8aa459d8fce66ffdb1256f3d8386e))
* **form:** read a radio with no choice, and hide the title of a section ([cbbf397](https://github.com/middag-io/middag-php-moodle/commit/cbbf397895247c26c5f447fbc5a876324ae80d14))


### Refactoring

* **http:** leave the waiting notices to the framework ([3a5ec87](https://github.com/middag-io/middag-php-moodle/commit/3a5ec878bc61b27782e584573b99fa7601a907ec))

## [2.0.0-rc.37](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.36...v2.0.0-rc.37) (2026-12-30)


### Bug Fixes

* **bus:** give a recurring command that goes to the queue one run at a time ([ba9cc58](https://github.com/middag-io/middag-php-moodle/commit/ba9cc5822ecaa9bff319734f12c007d5f18df220))
* **bus:** keep the turn on a site that logs its queries ([83fab6c](https://github.com/middag-io/middag-php-moodle/commit/83fab6c5ef0cf626e463be289e17bc09d6c72743))
* **bus:** tell the turn about the rows that a tick refuses or gives back ([6b2bf58](https://github.com/middag-io/middag-php-moodle/commit/6b2bf58ab762753ba20845372b377085c63cc57c))

## [2.0.0-rc.36](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.35...v2.0.0-rc.36) (2026-12-30)


### Features

* **privacy:** need the framework that reads the stored messages ([905f11e](https://github.com/middag-io/middag-php-moodle/commit/905f11e3a0f30ba96869934a0b8e68dee557cb78))
* **privacy:** put the stored messages in the privacy tool of Moodle ([3e99021](https://github.com/middag-io/middag-php-moodle/commit/3e9902199759ca615eeb179cddce33e6a5c79079))
* **privacy:** put the stored messages in the privacy tool of the host ([cc1eae1](https://github.com/middag-io/middag-php-moodle/commit/cc1eae186763e103b94a45a8ad993cef0637a09e))


### Bug Fixes

* **database:** give our error for a lone write whose commit is refused ([c377c32](https://github.com/middag-io/middag-php-moodle/commit/c377c328325a310f56269afe152d2f068148ec4e))
* **form:** accept the file of a Moodle form, and correct the refused commit and the text of an e-mail ([cfc6512](https://github.com/middag-io/middag-php-moodle/commit/cfc6512fa236e447cbcd959fffc1dd6988fe90e2))
* **form:** accept the file of a Moodle form, and give our error for a refused commit ([f92812a](https://github.com/middag-io/middag-php-moodle/commit/f92812a2b72b240a33e3e1dbd35d12136b8db526))


### Documentation

* **upgrading:** say that a module missing from the list stops the whole plugin ([3d019af](https://github.com/middag-io/middag-php-moodle/commit/3d019afa05ad98d4732b9004d5ccca2ca8f500b1))

## [2.0.0-rc.35](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.34...v2.0.0-rc.35) (2026-12-30)


### Features

* **runtime:** a module that is off does not start, and the log says why ([af89b64](https://github.com/middag-io/middag-php-moodle/commit/af89b64df204f82b6f9b1ce823bd45d060ed3471))
* **runtime:** the first start of a new version leaves one line in the log ([d5a70cf](https://github.com/middag-io/middag-php-moodle/commit/d5a70cff82b854b5b025935bb3d2218dd71b2c06))


### Bug Fixes

* **bus:** a message that cannot move no longer hides the ones that Moodle gave up on before it ([3355a9c](https://github.com/middag-io/middag-php-moodle/commit/3355a9c9cf7dad0ac06dd8f70e2d51c89b63ec28))
* **bus:** the command that repeats a failed message uses the console of the library, as the others do ([ad7e1f6](https://github.com/middag-io/middag-php-moodle/commit/ad7e1f641aebc6c113551956f8cf76e306c6a64a))
* **bus:** the failure of a recurring command in cron reaches the tool of errors ([58de76f](https://github.com/middag-io/middag-php-moodle/commit/58de76f5ebbf107d931b27849b5f82b7650cffc3))
* **bus:** work that Moodle gave up on is kept also when nobody lists the failures ([ca57201](https://github.com/middag-io/middag-php-moodle/commit/ca5720173bb3340c0aede44b281d2f5b9be9b4f9))
* **runtime:** mark a version when Moodle installed it, and stop a module that needs one that is not listed ([6e5c382](https://github.com/middag-io/middag-php-moodle/commit/6e5c382a8fe028d4013f0411137940216d3dd49e))
* **runtime:** mark the version that a plugin declares, once Moodle installed its files ([a20634a](https://github.com/middag-io/middag-php-moodle/commit/a20634a959a26e98617f13e63020175d1b29ec74))
* six corrections of the scope of the 2.0.0 ([e403539](https://github.com/middag-io/middag-php-moodle/commit/e4035398d4ea62c49c82ae45124fd4dfa4aa5f25))
* **translation:** a text that no language has is said in the log also when a service asks for it ([15b4c73](https://github.com/middag-io/middag-php-moodle/commit/15b4c7333a1a2745e269df506eb3bad5f5d4bca1))


### Documentation

* **logging:** a late pass of the plugin binds a logger with no protection ([9937487](https://github.com/middag-io/middag-php-moodle/commit/9937487a4f1894326a2023fbdadd0f7291cd136d))
* say what goes on in a module that is off and what a purge of the caches repeats ([86a8bd9](https://github.com/middag-io/middag-php-moodle/commit/86a8bd95c88f4e90100620bf5b45c710959addf6))
* say what the log has of a missing text and of a new version ([eb78ff8](https://github.com/middag-io/middag-php-moodle/commit/eb78ff81558782a89f7389d5279a85b40683e833))

## [2.0.0-rc.34](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.33...v2.0.0-rc.34) (2026-12-29)


### Features

* **bus:** a lost delivery that runs again is told once ([2374356](https://github.com/middag-io/middag-php-moodle/commit/2374356740e8cb8bc4c95a6e2b97d2599521d782))
* **bus:** a script that asks with nobody to answer receives no and ends with 3 ([fe750f7](https://github.com/middag-io/middag-php-moodle/commit/fe750f7060f3a1ad00b7007c97c34b7bb0e8ed33))
* **bus:** the console of a script comes from the container and uses the dispatcher of the plugin ([d2b8b36](https://github.com/middag-io/middag-php-moodle/commit/d2b8b36ed08c9a5621febcc674a649ad5fb433a1))
* **database:** a boundary says when the server ended the transaction ([98531a8](https://github.com/middag-io/middag-php-moodle/commit/98531a89e22cd7ad622ed3e04547de3234aa5d09))
* **database:** a write that leaves out a required text is refused ([e83cc05](https://github.com/middag-io/middag-php-moodle/commit/e83cc05a48c053bf8054788f8adbf818c8b57dd9))
* **database:** the work of a transaction says that it is inside one, whoever opened it ([1ea03cc](https://github.com/middag-io/middag-php-moodle/commit/1ea03cc8ac8ebcf5219a7ee1f7069289fa4e7851))
* **filesystem:** a write in the data folder checks a digest and reads back what it wrote ([2636c5f](https://github.com/middag-io/middag-php-moodle/commit/2636c5fa86b00cac09d7dbc4641e047cf067a7ce))
* **http:** the ranges of the framework hold beside the blocked hosts of the site ([07e4f59](https://github.com/middag-io/middag-php-moodle/commit/07e4f59d3357fe5ab83a42b7f978136e2cd14586))
* **logging:** a logger of the plugin cannot stop who writes, and the trace keeps its names ([06b2809](https://github.com/middag-io/middag-php-moodle/commit/06b28093fd4da334fca3dab8bb22b3babac692ed))
* **runtime:** a plugin that did not start answers 503, and does not start while the site is updated ([a4065f5](https://github.com/middag-io/middag-php-moodle/commit/a4065f5780181e40d90c402f8f20c2580f087ea6))
* the adapter over the next framework candidate ([852f08f](https://github.com/middag-io/middag-php-moodle/commit/852f08f0f4272c7c9c591f6658754fb5f6402e88))


### Bug Fixes

* **bus:** the line of a lost delivery has the class and the transport in its fields ([3ed65f9](https://github.com/middag-io/middag-php-moodle/commit/3ed65f9836647fcbb0b8e56e59b1d04096cd0fdd))
* **logging:** a number that is not one is written with no warning in PHP 8.5 ([7951290](https://github.com/middag-io/middag-php-moodle/commit/7951290e0bdbce509225274b498a3189567b9884))
* **logging:** a plugin that gives its logger to the ready container starts, with the logger protected ([60f5d1b](https://github.com/middag-io/middag-php-moodle/commit/60f5d1b0223765e659d032aeebaa94133d4a14ca))
* **logging:** one record is one line, with a mark for each value and the id at its end ([1ea2aab](https://github.com/middag-io/middag-php-moodle/commit/1ea2aab618db070c18cf88bb7f00991138e23451))
* **mail:** the rules of the framework hold for the mailer of the plugin, and a site with its mail off says it ([7b98c05](https://github.com/middag-io/middag-php-moodle/commit/7b98c05cac4206a76cc1f44121c6754240e03eb5))
* no value of a field stops who writes to the log, and the guards of the adapter have their tests ([024856d](https://github.com/middag-io/middag-php-moodle/commit/024856db33681c8ae2b98c3e9fddc3ac92429524))


### Documentation

* **logging:** the shape of a line as it is written ([218835b](https://github.com/middag-io/middag-php-moodle/commit/218835b1325190fa5395459558fba6d4353bf8a7))
* the mail of a test site, reports of errors and the limits of the adapter ([a60bc3f](https://github.com/middag-io/middag-php-moodle/commit/a60bc3f1c1dd1165c3253263140d4db0d57b9a89))
* what the adapter promises and asks for in 2.0.0-rc.34 ([56b5f59](https://github.com/middag-io/middag-php-moodle/commit/56b5f5995dbc809e04b4fab78b1075cc8d751351))

## [2.0.0-rc.33](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.32...v2.0.0-rc.33) (2026-12-28)


### ⚠ BREAKING CHANGES

* **mail:** a failed e-mail says who did not get it
* **http:** follow the framework's https-only client and its exceptions
* **database:** the first failure ends the transaction, also when caught
* **filesystem:** write refuses a taken path, and a file opens to be read in pieces
* **bus:** work sent under login-as goes on with both names, within its limit
* **http:** read a typed time in the user's time zone without the plugin binding it
* **config:** a blank setting goes back to the default, and each value says its source
* **support:** correct the activity link, the course page, the task reads and the run answer
* **runtime:** run a file of code in the data folder only when turned on
* **definition:** a new permission enters only the roles that the code names
* **database:** a database error from the connection is ours, with no text of the database
* **support:** remove RouterBridgeSupport::register(), which did nothing

### Features

* **bus:** a run by hand takes the turn of the scheduled task ([cc7040f](https://github.com/middag-io/middag-php-moodle/commit/cc7040fb0302f133740d3c1ae70e2b05d27177ed))
* **bus:** hold a lost delivery of a type that waits for a person ([8f8fadd](https://github.com/middag-io/middag-php-moodle/commit/8f8faddc15a0ac2f51526353c46a35840caef56e))
* **bus:** keep a queued message that cannot be read ([515e243](https://github.com/middag-io/middag-php-moodle/commit/515e243fdf5b4a7f5a87dc7fd312dad13c8db9c4))
* **bus:** run a recurring command by hand from a script ([031e0ae](https://github.com/middag-io/middag-php-moodle/commit/031e0aefe07834a1f800c07ae6375817ade8d8c5))
* **bus:** say which table holds the messages that cannot be read ([f29e775](https://github.com/middag-io/middag-php-moodle/commit/f29e7759e2ddd13534fb9965758e41c454f6f2ee))
* **bus:** work sent under login-as goes on with both names, within its limit ([76b04e7](https://github.com/middag-io/middag-php-moodle/commit/76b04e7ffb606fc611778274ba8ac2ee020e4a95))
* **cache:** keep the cache out of an open transaction ([96df9f2](https://github.com/middag-io/middag-php-moodle/commit/96df9f2bde29ddf41f4bdef0033862683c024a7b))
* **config:** a blank setting goes back to the default, and each value says its source ([329de54](https://github.com/middag-io/middag-php-moodle/commit/329de54befbe558d1eca06354a1cdf056be5f4dc))
* **database:** a repeated key has its own error ([4e4224d](https://github.com/middag-io/middag-php-moodle/commit/4e4224d880cfd7ca2b2808a85578dcffa6bda98a))
* **database:** run a work after the commit ([7687d85](https://github.com/middag-io/middag-php-moodle/commit/7687d85394400b16feed2c9183edda5bd341dc12))
* **database:** the first failure ends the transaction, also when caught ([c5029c6](https://github.com/middag-io/middag-php-moodle/commit/c5029c632dca959e0879ddd300d71f537ca3b2cb))
* **filesystem:** write refuses a taken path, and a file opens to be read in pieces ([4d5150c](https://github.com/middag-io/middag-php-moodle/commit/4d5150cfe0a25784b03dcd5bd893f0f56c146d5c))
* **http:** read a typed time in the user's time zone without the plugin binding it ([26f7f08](https://github.com/middag-io/middag-php-moodle/commit/26f7f084a1a6d7838e4bb18c8b87e2df1efdc40d))
* **http:** refuse a web service token in the address ([063abd1](https://github.com/middag-io/middag-php-moodle/commit/063abd15ded93d1f0d87416fe316d19250b26eb5))
* **logging:** say who acted in each line without the plugin binding it ([dfe411b](https://github.com/middag-io/middag-php-moodle/commit/dfe411b2b116454524198f1332a94723f923b732))
* **logging:** say who acted without the plugin binding it ([3b2b309](https://github.com/middag-io/middag-php-moodle/commit/3b2b30914fc8a5988af1bdabb07d869b57ef7b5a))
* **logging:** the id of the request in the log line and in outbound calls ([add9408](https://github.com/middag-io/middag-php-moodle/commit/add94088a39d484aae4159c89295bfa21a3cd120))
* **logging:** turn on the detailed log of one part from a script ([2d9bc8b](https://github.com/middag-io/middag-php-moodle/commit/2d9bc8bb887a7178ea2c4be17449c36bf06913b4))
* **mail:** a failed e-mail says who did not get it ([05b3f5e](https://github.com/middag-io/middag-php-moodle/commit/05b3f5e9b06f3389b16360fd046ea66d02c2c097))
* **privacy:** Moodle's privacy tool drives the places of personal data ([bfdd4c9](https://github.com/middag-io/middag-php-moodle/commit/bfdd4c93c1ef268ff92dda44d8a93f3138f42680))
* **runtime:** leave out a module of another plugin that fails ([207483a](https://github.com/middag-io/middag-php-moodle/commit/207483a709c435f1991f9ae9c142d5aea767961d))
* **runtime:** say on the status page that a plugin does not start ([ff25725](https://github.com/middag-io/middag-php-moodle/commit/ff25725b4a9b7f8f9b3a40003c8396515dcf92c1))
* **security:** end every session of a user in one call ([c365e24](https://github.com/middag-io/middag-php-moodle/commit/c365e243afa0c1280ebc47bc71fefa8979dda091))
* **security:** say which capability keys the plugin declares ([53b8319](https://github.com/middag-io/middag-php-moodle/commit/53b8319a14cc444d33cb4a63b621772a4966a947))
* **support:** give an address that downloads the file ([24bcf0f](https://github.com/middag-io/middag-php-moodle/commit/24bcf0fe4d2cdae2cbe1fbd19006e8464c73a9ac))
* **support:** remove RouterBridgeSupport::register(), which did nothing ([e269b64](https://github.com/middag-io/middag-php-moodle/commit/e269b64cadcf28d747b2873dbc97c9c92d81cdf1))
* **support:** say whether locked work ran or the resource was busy ([eafe32d](https://github.com/middag-io/middag-php-moodle/commit/eafe32df07c270b5c59bf9de7e88260adc273830))
* **user:** let createUser() tell other plugins about the new account ([462a67d](https://github.com/middag-io/middag-php-moodle/commit/462a67d5f46e808865d7763134ef3a7eb9529fc0))


### Bug Fixes

* **bus:** hold what was lost even when the process died; keep a sync dispatch under login-as ([4e067bd](https://github.com/middag-io/middag-php-moodle/commit/4e067bd110ce5c5db8f1c94c93b7aac1fc4e1038))
* **bus:** keep the limit of a login-as in work sent from cron ([af50682](https://github.com/middag-io/middag-php-moodle/commit/af50682bd73a3fd31291ac9576f85ef10bbac157))
* **bus:** let a person repeat work that was held ([9b9240f](https://github.com/middag-io/middag-php-moodle/commit/9b9240f8600ff33e0a74cd8fd4ebd33d31e78091))
* **bus:** list the work that Moodle gave up on among the failures ([ecfde86](https://github.com/middag-io/middag-php-moodle/commit/ecfde868ebd6f38b4d744b05fd653d43814c3a95))
* **cache:** do the work when the cache fails, and let its error reach the caller ([b84da5a](https://github.com/middag-io/middag-php-moodle/commit/b84da5ab52c6b0177783dd9c4c39533ca6c8310e))
* **cache:** go on when Moodle cannot open the cache ([fdc6f05](https://github.com/middag-io/middag-php-moodle/commit/fdc6f05f3ed0724ad13b2751df5cc539308d2add))
* **cache:** keep nothing of a transaction that may be undone in CacheSupport ([ac6a10e](https://github.com/middag-io/middag-php-moodle/commit/ac6a10ed295c2bd837d4d4bd7f8a1b1ac1bec3d1))
* correct what the review of this branch found ([1c1c157](https://github.com/middag-io/middag-php-moodle/commit/1c1c1575452ddb6838a6c063209287055b85a676))
* **database:** a database error from the connection is ours, with no text of the database ([dacf661](https://github.com/middag-io/middag-php-moodle/commit/dacf661ffabb772f96f39251e0b1dc70ef678899))
* **definition:** a new permission enters only the roles that the code names ([db0f8d6](https://github.com/middag-io/middag-php-moodle/commit/db0f8d66e255c197459957c52d837e6ea7626fa4))
* **domain:** keep an empty time empty, and a local plugin on in every place ([c8ce4ed](https://github.com/middag-io/middag-php-moodle/commit/c8ce4edc3c580b8b54aa37a0d826dde5d933e418))
* **domain:** read a column that Moodle leaves empty ([2057d1e](https://github.com/middag-io/middag-php-moodle/commit/2057d1e20d509958bfbac0e0d517912c979f5340))
* **enrolment:** entity serialisation ([b68b8e7](https://github.com/middag-io/middag-php-moodle/commit/b68b8e7f1233962b558d57b5108de0db175211c5))
* **enrolment:** keep the days of an enrolment, and take a last day ([4e870c4](https://github.com/middag-io/middag-php-moodle/commit/4e870c4e82b6d4ce435a69948ab308636c2da77e))
* **enrolment:** reopening of an enrolment ([0ef6d02](https://github.com/middag-io/middag-php-moodle/commit/0ef6d029ce8695943e231b064d9c489e70e88e35))
* **enrolment:** status change of a course ([70763c8](https://github.com/middag-io/middag-php-moodle/commit/70763c86dc27903bc2592157e6f3db78aefbbd29))
* **entity:** entity serialisation ([9e7c600](https://github.com/middag-io/middag-php-moodle/commit/9e7c600f4b1e8cb367871d8c85e039ee1ee51d36))
* **form:** keep empty in a Moodle form what the person emptied ([39c5280](https://github.com/middag-io/middag-php-moodle/commit/39c52803480de4814e0bf9401536dd6bd92372b8))
* **form:** name of the form ([e0525b0](https://github.com/middag-io/middag-php-moodle/commit/e0525b032a914999a2b856efac6c659f32f82e61))
* **form:** show in a Moodle form the choice that is not offered any more ([f35e53e](https://github.com/middag-io/middag-php-moodle/commit/f35e53ed82e85e5573bde055113418e8aabbce6d))
* **form:** show the text of a label in a Moodle form ([20568cc](https://github.com/middag-io/middag-php-moodle/commit/20568cc0db7a931d6a01fb0f2e98e0064969c63a))
* **http:** follow the framework's https-only client and its exceptions ([430342f](https://github.com/middag-io/middag-php-moodle/commit/430342fd6c51c37aa714c8cc508a7ac8d564395e))
* **http:** keep the error page in its response, name what failed and clean the Markdown page ([a60bc6c](https://github.com/middag-io/middag-php-moodle/commit/a60bc6c74fe116e36eaca3c9254f88d00b177461))
* **http:** keep the format of a public page with a token in its address ([d909b85](https://github.com/middag-io/middag-php-moodle/commit/d909b85f3e696722f13c089269e075f09e4617b4))
* **logging:** hide in every log what the application asks to hide ([ccc0611](https://github.com/middag-io/middag-php-moodle/commit/ccc0611c1b230cf7c7f45d8420cecc992e66ad7f))
* **logging:** hide secrets also where there is no container to ask ([c063ed8](https://github.com/middag-io/middag-php-moodle/commit/c063ed8d706daebab849f3d5f0af181ba9fc1c2c))
* **logging:** let a discarded container go when somebody keeps the logger ([72e746e](https://github.com/middag-io/middag-php-moodle/commit/72e746e04da539741d083fc08ce6ce6288ce719b))
* **message:** every message has plain text, and names arrive as written ([1f0da25](https://github.com/middag-io/middag-php-moodle/commit/1f0da25deb9c07faec318716d28f32cadc70005c))
* **message:** temporary attachment folder ([43bf732](https://github.com/middag-io/middag-php-moodle/commit/43bf7323c537c82ce4a34fa0be894930a6d683fd))
* **platform:** take a plugin name with _, encode file names and read a plugin with no switch as on ([26911c6](https://github.com/middag-io/middag-php-moodle/commit/26911c6f2037a1c8399c2d89d89300408cdad02d))
* **privacy:** ask every provider also after one that fails ([d1cb66d](https://github.com/middag-io/middag-php-moodle/commit/d1cb66d77e64aab11f5a164620b364a4c6113e25))
* **runtime:** approve code of the data folder by its resolved path ([451a103](https://github.com/middag-io/middag-php-moodle/commit/451a103cbdd60cb15e671a57889130ec1d8b0bff))
* **runtime:** bind the transaction manager ([24cd7bf](https://github.com/middag-io/middag-php-moodle/commit/24cd7bf57eeb7ea80f9f20a1fac8b7b32a66e135))
* **runtime:** give the same services in either order of the composition root ([bc31f83](https://github.com/middag-io/middag-php-moodle/commit/bc31f83116636bed379534670d57cb26fe7e1200))
* **runtime:** run a file of code in the data folder only when turned on ([cabb4a8](https://github.com/middag-io/middag-php-moodle/commit/cabb4a8825063b745c9ac473c3ef2ff4509badd4))
* **schema:** accept the column types that the other hosts accept ([4b2e704](https://github.com/middag-io/middag-php-moodle/commit/4b2e70454cb05b44c90d9ce023fc2adce27b34a1))
* **support:** correct the activity link, the course page, the task reads and the run answer ([5adcb47](https://github.com/middag-io/middag-php-moodle/commit/5adcb47414a7bf35654f23d996d8216546547cfc))
* **translation:** choose the form of a text by its number ([5ac9be4](https://github.com/middag-io/middag-php-moodle/commit/5ac9be40134bdbcf0045355897c14665d5545c7f))
* **url:** address classification ([a202e46](https://github.com/middag-io/middag-php-moodle/commit/a202e46e89f36e119e78de1c391d219c918ab62c))
* **url:** site address ([50e6ed4](https://github.com/middag-io/middag-php-moodle/commit/50e6ed49a1fba1ec5ba93167de286e64325e5e2d))
* **user:** entity serialisation ([185f807](https://github.com/middag-io/middag-php-moodle/commit/185f8072e5a5baf8281909b733191a7d240af9b5))
* **user:** password handling on account writes ([34cec53](https://github.com/middag-io/middag-php-moodle/commit/34cec531775fd65080ba50f63d7a3bce6ed612ba))
* **user:** sign-in method of a new account ([2925b67](https://github.com/middag-io/middag-php-moodle/commit/2925b670a2d5f4b6a221d95f68ee15d17ed3616a))
* **user:** tell other plugins about a new account after its profile fields are saved ([8401d1c](https://github.com/middag-io/middag-php-moodle/commit/8401d1c40bcf6f17eaae14d121cd45e29a57cf6e))


### Refactoring

* **http:** keep the listeners of the controller event in one pass ([ed82477](https://github.com/middag-io/middag-php-moodle/commit/ed82477f9d04892e8f2fc17e21d3bfdbb137eda8))


### Documentation

* **logging:** say that the detailed log needs a factory of the plugin ([8c3fb33](https://github.com/middag-io/middag-php-moodle/commit/8c3fb33b1453b199210cc66ed8ff55371ae2f477))
* one entry for who acted in a log line ([c26b667](https://github.com/middag-io/middag-php-moodle/commit/c26b667876045b939f48beeaab68bf57b2775f0a))
* reopening of an enrolment ([10adb39](https://github.com/middag-io/middag-php-moodle/commit/10adb39b594fb6f57d7c7b9b164915e42adbc79e))
* say what the four extension points do today ([9201d13](https://github.com/middag-io/middag-php-moodle/commit/9201d13d8404e6fb39c4324dd6268b7332941061))
* **upgrade:** keep the entry of createUser() under its version ([38cb08b](https://github.com/middag-io/middag-php-moodle/commit/38cb08baf30e5f7b532d3ec58cc694d93e3fc114))
* **upgrade:** say that another page may put an old value back in the cache ([5407703](https://github.com/middag-io/middag-php-moodle/commit/54077034e96e9b2ce0a3cf935ab4e8c5758d4f1b))
* **upgrading:** correct the entries that contradicted each other ([1dd1186](https://github.com/middag-io/middag-php-moodle/commit/1dd11869325ba650e47c9ec89a4f04fa8617a3bf))
* **upgrading:** say that a route of r.php is open to other sites ([9fdb3e9](https://github.com/middag-io/middag-php-moodle/commit/9fdb3e9577a42cf8dfc3f97406e6e20f56b38a3a))
* **upgrading:** say what the cache does in a transaction opened on the database ([5208864](https://github.com/middag-io/middag-php-moodle/commit/5208864ac61d3f57ee0255a6a5168da468b5310e))
* **upgrading:** say when a caught failure is saved ([65246dd](https://github.com/middag-io/middag-php-moodle/commit/65246dd089dbbdc5bb4fdbd859fbbb0468b461cc))

## [2.0.0-rc.32](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.31...v2.0.0-rc.32) (2026-12-23)


### What to check when you update

* **A transaction that the database ended now fails.** After a deadlock that your code caught, `transaction()` and `executeAtomic()` throw at the end and `executeGraceful()` returns the failure. Before, they answered as if everything had been saved. Catch the failure outside the transaction, and decide there whether to start again.
* **A change of table inside the transaction also fails at the end in MySQL and MariaDB.** Run it before or after.
* A caught failure that undoes only its own statement, such as a repeated key, stays as in Moodle: the rest is saved. On PostgreSQL this now includes what the adapter had written before it.
* It needs `middag-io/framework` 2.0.0-rc.37.

[`UPGRADING.md`](https://github.com/middag-io/middag-php-moodle/blob/main/UPGRADING.md) says what to do in each case.


### Bug Fixes

* **database:** fail a transaction that the database ended ([1c74ebb](https://github.com/middag-io/middag-php-moodle/commit/1c74ebb4847c5dab8ee559f23b49bc724dc972cf))
* **database:** keep a write that fetch() reads back after a caught failure ([3e62642](https://github.com/middag-io/middag-php-moodle/commit/3e626427e8cd97f16141409ca84d76d3662b2eef))
* **database:** tell a lost transaction on SQL Server by its number ([6419d42](https://github.com/middag-io/middag-php-moodle/commit/6419d426ad60e3dade90280b04dd67d2706d5692))

## [2.0.0-rc.31](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.30...v2.0.0-rc.31) (2026-12-23)


### Bug Fixes

* **bus:** a failed task gives Moodle a reference to the log ([dbed7b1](https://github.com/middag-io/middag-php-moodle/commit/dbed7b1b21d445eec36d28b76705479987ad45f7))
* **logging:** MoodleLogger goes through the framework's redactor ([f9cffac](https://github.com/middag-io/middag-php-moodle/commit/f9cffac3765004366b8dc517c55fd506d81392ee))

## [2.0.0-rc.30](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.29...v2.0.0-rc.30) (2026-12-23)


### Bug Fixes

* **http:** keep the subdirectory of the site in a resolved URL, once ([320336b](https://github.com/middag-io/middag-php-moodle/commit/320336b1544b88cc3517d85e7a8693c60586fc1c))
* keep the site subdirectory in resolved URLs and state the 2.0.0 limits ([f7d64ee](https://github.com/middag-io/middag-php-moodle/commit/f7d64ee7706766ee033477e98a07214fe2c82848))


### Documentation

* state the wrapper exception, at least once delivery and the security limits ([d0185d8](https://github.com/middag-io/middag-php-moodle/commit/d0185d8fcbfae9e6109f10ca9e81de3d8229e859))

## [2.0.0-rc.29](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.28...v2.0.0-rc.29) (2026-12-19)


### Features

* **bus:** accept any durable failure transport for an adhoc queue ([bf04052](https://github.com/middag-io/middag-php-moodle/commit/bf040529e50dac48c3301a1ff86dea75a8921ed6))


### Bug Fixes

* **deps:** require middag-io/framework ^2.0.0-rc.33 ([dcfca0d](https://github.com/middag-io/middag-php-moodle/commit/dcfca0d9bd70bc62a1f3d51d7824c0ecc4c7268d))

## [2.0.0-rc.28](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.27...v2.0.0-rc.28) (2026-12-18)


### Features

* **security:** read the web-service token from the X-Middag-Token header ([1300b79](https://github.com/middag-io/middag-php-moodle/commit/1300b79959a490f553d75e0fd19101e4d2805e96))


### Bug Fixes

* **security:** ask for the running session only where Moodle has the method ([e80f888](https://github.com/middag-io/middag-php-moodle/commit/e80f88869fb37641605e1b8f98e6d9adfd751dae))
* **security:** never treat a running session as cookieless ([29ac731](https://github.com/middag-io/middag-php-moodle/commit/29ac7311d2f682df28e566ba38a30842ea443a37))
* **security:** treat a Moodle 5.3 route without cookies as a cookieless entry ([4fe3e5f](https://github.com/middag-io/middag-php-moodle/commit/4fe3e5f81deb46498f4404148eecb8e76b9fdf44))


### Refactoring

* **security:** read the 5.3 cookie state in its own method ([8c1f2da](https://github.com/middag-io/middag-php-moodle/commit/8c1f2da61f2fce735c4ef3ee4bdb7a59cb4e7db7))

## [2.0.0-rc.27](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.26...v2.0.0-rc.27) (2026-12-18)


### Bug Fixes

* **routing:** tell the kernel a request came in through Moodle's native router ([eb2a5cf](https://github.com/middag-io/middag-php-moodle/commit/eb2a5cf58806b554ea0d089a94b0827aac6e20fa))


### Documentation

* **routing:** say the native router mark is not proof of origin ([7e87918](https://github.com/middag-io/middag-php-moodle/commit/7e879185a50da3a35d5e3d0da3aed6149e2f515b))

## [2.0.0-rc.26](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.25...v2.0.0-rc.26) (2026-12-17)


### Bug Fixes

* 2.0.0 stable gates — route env, plugin scope, PHPStan level 8 and coverage ([30d8e65](https://github.com/middag-io/middag-php-moodle/commit/30d8e65c2e320277fd6e08c95b6df9c23af1d4a6))
* **ci:** count the whole suite in the coverage floor ([e53a11a](https://github.com/middag-io/middag-php-moodle/commit/e53a11a1c24fbd050b8ff37917d7d440d4c59e30))
* **inertia:** write the plugin scope on the mount element ([cbf2ca0](https://github.com/middag-io/middag-php-moodle/commit/cbf2ca03f206bac689dc47a596beb676d620ad54))
* **routing:** pass the host route env to the framework's route loader ([03c3998](https://github.com/middag-io/middag-php-moodle/commit/03c3998715f45683ab4cd4680d2b3c808869588d))


### Documentation

* **api-stability:** give the host wrappers the full [@api](https://github.com/api) promise ([112e74f](https://github.com/middag-io/middag-php-moodle/commit/112e74f2cb72f3065de20e52d60b872542a3c5dd))
* **contributing:** state that the coverage floor is aggregate ([8f307cf](https://github.com/middag-io/middag-php-moodle/commit/8f307cf124357b77634fb3b0b26223cee3ac7058))

## [2.0.0-rc.25](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.24...v2.0.0-rc.25) (2026-12-15)


### Features

* **routing:** resolve a route to a local URL through the contract's seam ([9129d49](https://github.com/middag-io/middag-php-moodle/commit/9129d498197933e556555c92602cbd2b00de20ed))


### Bug Fixes

* **deps:** require framework 2.0.0-rc.27, whose InertiaAdapter holds a URL resolver ([3a6ce80](https://github.com/middag-io/middag-php-moodle/commit/3a6ce801afdce3715f94ed55701074cff0add8b7))

## [2.0.0-rc.24](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.23...v2.0.0-rc.24) (2026-12-15)


### Bug Fixes

* **runtime:** apply a pending local cache purge before the container dump ([96c3534](https://github.com/middag-io/middag-php-moodle/commit/96c3534c86aae2ffdda44eb178c2b0f91abc4cc9))
* **runtime:** apply a pending local cache purge before the container dump ([9136a52](https://github.com/middag-io/middag-php-moodle/commit/9136a524197a5220d9a7ee679681c4fa6bfcd7ca)), closes [#254](https://github.com/middag-io/middag-php-moodle/issues/254)

## [2.0.0-rc.23](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.22...v2.0.0-rc.23) (2026-12-15)


### Features

* **http:** read the date input time zone from the user's Moodle time zone ([2f227b9](https://github.com/middag-io/middag-php-moodle/commit/2f227b9b77a1eb710fdac1f0b1caae56111e4c20))


### Bug Fixes

* build framework forms in setForm() and log Messenger dispatches only from WARNING up ([ffb2e6e](https://github.com/middag-io/middag-php-moodle/commit/ffb2e6efa28b34709654c1583fee4974451b507f))
* **deps:** require middag-io/framework ^2.0.0-rc.25 for the input time zone port ([9e7509b](https://github.com/middag-io/middag-php-moodle/commit/9e7509b310f32b3df6d3b2a96156db71e815ed75))
* **http:** build a framework form named in setForm() with its validator ([03f03e5](https://github.com/middag-io/middag-php-moodle/commit/03f03e52e7d95dae17170e70377123a48aee0a52))
* **http:** keep a framework form from setForm() out of the moodleform paths ([c158abb](https://github.com/middag-io/middag-php-moodle/commit/c158abb2a36631295d8f45d12870a487c70c7ac7))
* **runtime:** check the root vendor directory of a plugin installed at the Moodle root ([da8b23e](https://github.com/middag-io/middag-php-moodle/commit/da8b23ef51236188faf246966af3aceecd928994))
* **runtime:** end the vendor directory walk at the project's Composer set ([bffb293](https://github.com/middag-io/middag-php-moodle/commit/bffb293027de473a471bf40fbf7b8f8cc7d3a32f))
* **runtime:** filter the worker logger too and wrap the original loggers ([819fafe](https://github.com/middag-io/middag-php-moodle/commit/819fafe14aed5d0c4fb8dc81797bc58193f2efd4))
* **runtime:** log Messenger middleware dispatches only from WARNING up ([7f252d4](https://github.com/middag-io/middag-php-moodle/commit/7f252d40cddcdb0724a18bdd4374d3618fed8386))


### Documentation

* describe both install modes, ZIP and Composer at the Moodle root ([099b580](https://github.com/middag-io/middag-php-moodle/commit/099b580d6d21647ec3bc7ce2c8109d15b69bc12c))
* **http:** make configuration() and htmlBootstrap() of MoodleInertiaBootstrap [@api](https://github.com/api) ([56ab6b0](https://github.com/middag-io/middag-php-moodle/commit/56ab6b075a4a2dfa577f7b0683e538d85e009abe))
* **http:** say that render() appends only a moodleform ([ac9699d](https://github.com/middag-io/middag-php-moodle/commit/ac9699d931bf869ffc12d059b858b3ca1baada25))
* **http:** spell out the input time zone binding and keep the stub user order ([82f5803](https://github.com/middag-io/middag-php-moodle/commit/82f5803c9611266c3780b0315e7fa59ee1621cba))
* state when Moodle's own vendor/ is compared and how a plugin loads its autoloader ([27139cb](https://github.com/middag-io/middag-php-moodle/commit/27139cb8f254df8ec433dec736ac8aeef2ec2ae4))

## [2.0.0-rc.22](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.21...v2.0.0-rc.22) (2026-12-08)


### Features

* **bus:** let a task row carry blocking and disabled ([45c7f91](https://github.com/middag-io/middag-php-moodle/commit/45c7f9115bbf4ac45145eca19a9079a30c7f5353))
* **bus:** let a task row carry disabled ([6b6b0d5](https://github.com/middag-io/middag-php-moodle/commit/6b6b0d56531828dfa0d0b2f22f579e0faf9d0406))


### Bug Fixes

* **bus:** drop the blocking argument; Moodle ignores the column ([2c99edc](https://github.com/middag-io/middag-php-moodle/commit/2c99edc411de20b1f2d266ed9b77941e2e0d4140))

## [2.0.0-rc.21](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.20...v2.0.0-rc.21) (2026-12-08)


### Bug Fixes

* **deps:** require middag-io/framework ^2.0.0-rc.21 ([aedf203](https://github.com/middag-io/middag-php-moodle/commit/aedf203362be8b0610bc2614975b5f8f884832c4))
* **deps:** require middag-io/framework ^2.0.0-rc.22 ([224a3c2](https://github.com/middag-io/middag-php-moodle/commit/224a3c2713b1e1395fa7db8d028e478d72cdbc8a))
* keep a delayed failed message unavailable until its delay is over ([0e5f778](https://github.com/middag-io/middag-php-moodle/commit/0e5f778496210ec73f06bc1bdb8e4165ecd31630))


### Documentation

* state that the BC report compares the subclasses of Moodle core classes ([c8e31c4](https://github.com/middag-io/middag-php-moodle/commit/c8e31c4ee9a86d0e1fd5bf816f87ac636d7d8fb3))

## [2.0.0-rc.20](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.19...v2.0.0-rc.20) (2026-12-07)


### Features

* build MoodleFailureTransport outside the kernel with the table name alone ([743416c](https://github.com/middag-io/middag-php-moodle/commit/743416c00ce85e01c30ac42991c6de280dac0e26))


### Bug Fixes

* **deps:** require middag-io/framework ^2.0.0-rc.19 ([68d642c](https://github.com/middag-io/middag-php-moodle/commit/68d642cc08e9b8b893e005b674da870fcf30ae9c))
* **deps:** require middag-io/framework ^2.0.0-rc.20 ([40fd70b](https://github.com/middag-io/middag-php-moodle/commit/40fd70bed522c554a502a178efcf2b7ffabed5e4))
* give a first visit page the system context and the request URL when the route set none ([214f00e](https://github.com/middag-io/middag-php-moodle/commit/214f00e95f304685ab52b21c4d70451ec99b1692))
* keep a run of dots out of a data attachment file name and remove the file after the send ([b6c0b47](https://github.com/middag-io/middag-php-moodle/commit/b6c0b47cebf4e8394782a46e34eb5cf32a7dda47))
* mark a sub-request that used the session or took a token private ([c347773](https://github.com/middag-io/middag-php-moodle/commit/c347773ccfa57a79fa4c945deee3b9ffdecf4426))
* name a builder that returns no Symfony container instead of asking for facadeBase ([1d99f52](https://github.com/middag-io/middag-php-moodle/commit/1d99f52b2d6fe4a3de022f1d1e45769307a8448e))
* name no user for the guest account and prove the system clause of the user context kit ([fa4b4c0](https://github.com/middag-io/middag-php-moodle/commit/fa4b4c075b74b51aaba687ff8ceb6bc170970ce7))
* put the current user back through the session manager in a web request too ([7d948cb](https://github.com/middag-io/middag-php-moodle/commit/7d948cbd05d11acaea92ca52f23846624bb60e2c))
* put the user back when a handler switches it on the paths that keep the current user ([0426ddc](https://github.com/middag-io/middag-php-moodle/commit/0426ddce117369ff468db90ffb71f37a004db7eb))
* refuse a NAT64 local-use proxy address with a non-zero u octet ([c7e29d5](https://github.com/middag-io/middag-php-moodle/commit/c7e29d52afeefb9e0ab5ba648db67b287afa19c5))
* send an attachment given as data through a file of the request directory ([beaf627](https://github.com/middag-io/middag-php-moodle/commit/beaf627388d0d0cbec7d63db66c5a9656610fcd6))


### Refactoring

* drop the u octet check the local-use guard already made ([7890942](https://github.com/middag-io/middag-php-moodle/commit/7890942804ebf677240c526d779d8610262f82b7))
* set the first visit context through PageSupport and drop a check Moodle already makes ([e673e83](https://github.com/middag-io/middag-php-moodle/commit/e673e83afef8bf27e85f735386ae1f914de25347))


### Documentation

* place the u octet rule after the layout reading and state who decides an explicit stamp ([617acf9](https://github.com/middag-io/middag-php-moodle/commit/617acf911837a10ccf3a12ea2c7d1c91a7f13b12))
* state the guest, CLI and failure transport cases of the user context and prove the CLI queue ([5db1820](https://github.com/middag-io/middag-php-moodle/commit/5db18201091bd51fe1d64f0e33f36959ba719ff5))

## [2.0.0-rc.19](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.18...v2.0.0-rc.19) (2026-12-07)


### Features

* name no user for system work and refuse login-as in MoodleUserContext ([547a710](https://github.com/middag-io/middag-php-moodle/commit/547a710b2f6a0dbe3309ea9a78f512f777be163e))


### Bug Fixes

* **deps:** require middag-io/framework ^2.0.0-rc.18 ([3065d80](https://github.com/middag-io/middag-php-moodle/commit/3065d805e1d7a86ee613e43ab79090ec531daf50))
* fail the boot of a container built without the kernel's facade base ([d7ea6ec](https://github.com/middag-io/middag-php-moodle/commit/d7ea6ec5ffe4c71e9924beae7b1d2953240e07b3))
* keep the user of a queued message in the envelope so an inactive user ends in the failure transport ([a3488fd](https://github.com/middag-io/middag-php-moodle/commit/a3488fda71ece6f3b14c18384c8eb60e11d30240))
* refuse a stamped user on the adhoc transport under login-as ([0f72fd2](https://github.com/middag-io/middag-php-moodle/commit/0f72fd20714f240600e601a9e3f6f3de2225bb0f))
* refuse Oracle Cloud's IPv6 metadata proxy and read NAT64 local-use addresses in every RFC 6052 layout ([0c8bb49](https://github.com/middag-io/middag-php-moodle/commit/0c8bb49d1095ca115ae543de32eeef2a6d52a08b))
* run a message without a stamped user as no user, never as the cron user ([5f9bd48](https://github.com/middag-io/middag-php-moodle/commit/5f9bd48eabf031d0ca28e9e21a8660349af7aaca))

## [2.0.0-rc.18](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.17...v2.0.0-rc.18) (2026-12-07)


### Features

* check facade slots through the framework's middag.facade_base ([c41e761](https://github.com/middag-io/middag-php-moodle/commit/c41e761519cc52bfa5a00df4cfc0c402d35e5912))


### Bug Fixes

* answer every capability in supports(), UpdateLimit false ([23898f0](https://github.com/middag-io/middag-php-moodle/commit/23898f0f31cbd83097cb82b854b3246fae7ac489))
* bind the config resolver with the plugin's component ([d0de9c0](https://github.com/middag-io/middag-php-moodle/commit/d0de9c0ce3f06a217ddfc375ce3a3f122cd6656b))
* **deps:** require middag-io/framework ^2.0.0-rc.16 ([2278f32](https://github.com/middag-io/middag-php-moodle/commit/2278f32478d348782c63017c87f15cfcb19586d5))
* **deps:** require middag-io/framework ^2.0.0-rc.17 ([9752079](https://github.com/middag-io/middag-php-moodle/commit/97520790c50955c284b12361a728b918381a64dc))
* refuse a proxy at any cloud metadata address and accept a fully qualified proxy name ([5eb6d29](https://github.com/middag-io/middag-php-moodle/commit/5eb6d295f494c08b7ea7aca257acf64376d45618))


### Refactoring

* read recurring commands and transports through the compile-time readers ([96e1ffc](https://github.com/middag-io/middag-php-moodle/commit/96e1ffc93979f1c924d01df47a36668a24108f39))

## [2.0.0-rc.17](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.16...v2.0.0-rc.17) (2026-12-07)


### Bug Fixes

* add MoodleBootstrap::checkFacadeSlots() ([709a39d](https://github.com/middag-io/middag-php-moodle/commit/709a39d444b0ef102e7d3e774d40ec1a6dcc1876))
* **deps:** require middag-io/framework ^2.0.0-rc.15 ([9f54a7f](https://github.com/middag-io/middag-php-moodle/commit/9f54a7f5bacef873ba155d7326697e4652f60b3e))
* enforce the capability map bijection and log an unmapped key ([076ae34](https://github.com/middag-io/middag-php-moodle/commit/076ae3481235e2b8442dfcc851145d8e9b4acd15))
* map a logical table name to the plugin's physical table ([be4db57](https://github.com/middag-io/middag-php-moodle/commit/be4db57b5eda28b96d1dcebe10004fd9345d3de1))
* project an exact every: interval onto Moodle cron fields ([7c8ae14](https://github.com/middag-io/middag-php-moodle/commit/7c8ae14698e7c31983e8a2af445c28572b5fdb71))
* read the component of a library version mismatch ([96df8bb](https://github.com/middag-io/middag-php-moodle/commit/96df8bb3878a32856b187816bcb2115bf304d3d3))
* refuse a prefixed or too long table name and state the core-table reach ([47c9b17](https://github.com/middag-io/middag-php-moodle/commit/47c9b17abdc6ce3cd887e8b93b7d24c9f5fda167))
* refuse a proxy at a link-local or metadata address ([62a98cd](https://github.com/middag-io/middag-php-moodle/commit/62a98cdc87be30767a2fb6088d515dda25bed82c))


### Refactoring

* call the consuming application a plugin in the runtime internals ([e6edd1e](https://github.com/middag-io/middag-php-moodle/commit/e6edd1ece412e639196174ece1f6a6783efecdc0))


### Documentation

* call the consuming application a plugin ([889de08](https://github.com/middag-io/middag-php-moodle/commit/889de0882c9bef808441bda3e0a31c595d92629c))

## [2.0.0-rc.16](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.15...v2.0.0-rc.16) (2026-12-06)


### Features

* promote the experimental port implementations to [@api](https://github.com/api) and retire the tier ([93d7aa6](https://github.com/middag-io/middag-php-moodle/commit/93d7aa66e60f5d27382d184c43c2f04d70c6b5c3))


### Bug Fixes

* close a doomed transaction at the outermost boundary ([b6be291](https://github.com/middag-io/middag-php-moodle/commit/b6be291a1d89ba75d8e55e63f25f46fa75bce6cc))
* **deps:** require middag-io/framework ^2.0.0-rc.14 ([73f28c2](https://github.com/middag-io/middag-php-moodle/commit/73f28c27648b0e33a4110737d46a8654d0f96471))
* refuse two facade classes with the same short name ([6aa87ad](https://github.com/middag-io/middag-php-moodle/commit/6aa87adc799d9980c5bae40c98a8501355dd42d8))
* wrap a non-Exception Throwable with Moodle's dmltransactionexception string ([3d3c189](https://github.com/middag-io/middag-php-moodle/commit/3d3c189adfe3ad4d793e7fc281717cd0e3a05b8b))


### Documentation

* experimental kernel in the decision records, sibling floors and support state categories ([308b63b](https://github.com/middag-io/middag-php-moodle/commit/308b63b8a75d94aa09e3ed82e62b75d65f6d2c04))
* security guarantees, ports, experimental types and static entry points of the adapter ([476c704](https://github.com/middag-io/middag-php-moodle/commit/476c7042ca4583b9d7345e326550f641a73131c6))
* session writes go through the plugin entry, not r.php ([f38026b](https://github.com/middag-io/middag-php-moodle/commit/f38026b6e11a0dc60634130176ad053ea16abd87))
* state Moodle's nested transaction behaviour and pin it ([fa033ae](https://github.com/middag-io/middag-php-moodle/commit/fa033ae5bae9bbfd6d663a25a9286b57683666b0))
* state the kernel's choice for each host-defined lifecycle point ([9ffc97b](https://github.com/middag-io/middag-php-moodle/commit/9ffc97bdfd70cc462babff6a9f854a30c6773699))

## [2.0.0-rc.15](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.14...v2.0.0-rc.15) (2026-12-06)


### Features

* count affected rows in MoodleConnectionAdapter::execute() ([348ed16](https://github.com/middag-io/middag-php-moodle/commit/348ed169bfb8be956dbb311a0b2ab7a8ee3ca56d))
* run the connection kit and the query-log guard on every engine ([7b931b2](https://github.com/middag-io/middag-php-moodle/commit/7b931b2f490b328180a9d445b5e74f3952ad5b60))
* write T-SQL pagination, row locks and upserts on mssql ([2bb2399](https://github.com/middag-io/middag-php-moodle/commit/2bb23999edc9118cd718209d63b9203eb9f670ad))


### Bug Fixes

* dearmor the Microsoft key without a prompt in the sqlsrv engine jobs ([8ff7cfd](https://github.com/middag-io/middag-php-moodle/commit/8ff7cfd0099514158ae58989c67e84c7477c1671))
* exclude the connection kit's updateOrInsert case from the integration job ([c6122ae](https://github.com/middag-io/middag-php-moodle/commit/c6122ae490752a860bb80c9db32bf041bc0f456d))
* hint every mssql source however it is spaced and restore NOCOUNT after an aborted MERGE ([129c94a](https://github.com/middag-io/middag-php-moodle/commit/129c94a3246c01a4e6efa4af64ab590190370cae))
* install the Microsoft ODBC driver for the sqlsrv engine jobs ([08487d8](https://github.com/middag-io/middag-php-moodle/commit/08487d871291bbfd6c6c416ac651241dbca77b9e))
* keep a double hyphen out of the integration config comment ([9e3d6c1](https://github.com/middag-io/middag-php-moodle/commit/9e3d6c1244e7babac53ef40f259c740509fad223))
* leave the sqlsrv dialect cases out of the sqlsrv engine jobs ([ee91d92](https://github.com/middag-io/middag-php-moodle/commit/ee91d926697a0defedcfd477ab26d820cbb00c3d))
* lock every joined table on mssql and keep a failed MERGE from leaving NOCOUNT on ([3e646fb](https://github.com/middag-io/middag-php-moodle/commit/3e646fbec4ffd5d06b182cc65c7061b390f7dba9))
* merge main into the mssql dialect ([4418cf2](https://github.com/middag-io/middag-php-moodle/commit/4418cf28ada102a418f15f7ef7de2e404eda0d14))
* merge the execute() failure wrapping and connection dboptions into the engine checks ([d17d194](https://github.com/middag-io/middag-php-moodle/commit/d17d194d9d6db1882b9b13994ceae9eb135dd7cf))
* merge the integration job exclusion of the kit's updateOrInsert case ([6e973ee](https://github.com/middag-io/middag-php-moodle/commit/6e973ee4d57dfe345213add7bb569b809ef7e637))
* pin the VALUES row split with a nested call in the mssql upsert test ([95faefa](https://github.com/middag-io/middag-php-moodle/commit/95faefaab4a4ea5458929d3e7815a7aba04a66f8))
* read dollar quotes in the RETURNING guard and pin the logslow boundary ([667041a](https://github.com/middag-io/middag-php-moodle/commit/667041a35bc02fe0d819c0dbb0f24b1c83036ad9))
* read the whole mssql FROM list before locking and order DISTINCT and UNION pages by column ([5e4d402](https://github.com/middag-io/middag-php-moodle/commit/5e4d4027822697d58afb4d37e545ad14bf0d7c58))
* rebuild Moodle's adhoc candidate queue before a tick decides no row is due ([d2c0347](https://github.com/middag-io/middag-php-moodle/commit/d2c03472a8ae71be3c6fe87fac207c99c3852a17))
* refuse a course-bound login-as on routes outside that course ([e025b64](https://github.com/middag-io/middag-php-moodle/commit/e025b64f3af4a48d7964a1ed540b871f80404437))
* refuse a login-as bound to any context below the system, and document its reach, the public-route user and the mobile service ([99c6f5e](https://github.com/middag-io/middag-php-moodle/commit/99c6f5e0c37e5b236e7c009fbd9ff32c130626d5))
* refuse a login-as session whose context cannot be read ([0e1bd90](https://github.com/middag-io/middag-php-moodle/commit/0e1bd909955c99eb9147fbb0a8d26f8852ef0dbc))
* refuse a tick inside a running Moodle task, and document the dead tick, the miniqueue reset cost and the lowest tested 4.5 release ([1d5d712](https://github.com/middag-io/middag-php-moodle/commit/1d5d712cf385c524231f15286e7438ff3b786f4d))
* wrap every execute() failure and read the guard from the connection ([36b8ac7](https://github.com/middag-io/middag-php-moodle/commit/36b8ac776cd6e15d9b35ddc179d1e4da547161e2))


### Documentation

* bearer reaches the framework from Moodle 4.5 to 5.2 and is answered by Moodle from 5.3 ([f5fce0b](https://github.com/middag-io/middag-php-moodle/commit/f5fce0b68b8c6627bc900f500df3ff9be3ed3f03))
* describe the native route as live from Moodle 4.5 and bearer handling per version ([a5c63d0](https://github.com/middag-io/middag-php-moodle/commit/a5c63d05734419b9b19d5b7dbb07f4970d6df10c))
* describe the real-Moodle integration suite and how to run it ([8566e11](https://github.com/middag-io/middag-php-moodle/commit/8566e11e38c99caba492cf6b750657a74531a739))
* note when the kit's updateOrInsert exclusion comes out ([30fc540](https://github.com/middag-io/middag-php-moodle/commit/30fc5407b78d7082a32c8a9a613e9ae2da86d3ea))
* record why the guarded client kit runs with a stand-in helper ([e9d9254](https://github.com/middag-io/middag-php-moodle/commit/e9d9254f342283658402e00bbc124250c9271dd1))
* state the same-version condition of two products and the guard that reports it ([b5ee166](https://github.com/middag-io/middag-php-moodle/commit/b5ee1666c2c15f44b497f6910ed3cce357afe54d))

## [2.0.0-rc.14](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.13...v2.0.0-rc.14) (2026-12-06)


### Features

* bind GuardedHttpClient with a Moodle destination guard ([5a2fa81](https://github.com/middag-io/middag-php-moodle/commit/5a2fa81c28cb23221e5af498b0b5c3db8e3b1a12))


### Bug Fixes

* declare psr/cache and psr/event-dispatcher, which src imports directly ([90c01a3](https://github.com/middag-io/middag-php-moodle/commit/90c01a316801460405d008d4e48345ae6a7896a5))
* harden the destination guard proxy and pin handling ([5c22680](https://github.com/middag-io/middag-php-moodle/commit/5c226804f58adde1d4f01cb47d30aec0a5f92f28))
* keep every checked address of a host so concurrent requests are not refused ([f565047](https://github.com/middag-io/middag-php-moodle/commit/f5650473a8eb012c476e02e4ec4908e61215bae0))


### Refactoring

* remove HttpClientAdapter ([3c9ba4a](https://github.com/middag-io/middag-php-moodle/commit/3c9ba4ad399af789e2f3f570433d3dee967b08c8))


### Documentation

* describe the proxy, bypass and redirect rules of the outbound client ([55bd237](https://github.com/middag-io/middag-php-moodle/commit/55bd237968bbf58b123af9fcddc82a2b2e2d5c9c))
* document the guarded outbound HTTP client and mark its tests coded ([d5eb27f](https://github.com/middag-io/middag-php-moodle/commit/d5eb27f6999455be6f6c51318cff7446f5c50bdc))
* put the decide and model slot docblocks on their methods ([f595d41](https://github.com/middag-io/middag-php-moodle/commit/f595d4181dc56529a514d42f74aba3d8813cd252))

## [2.0.0-rc.13](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.12...v2.0.0-rc.13) (2026-12-06)


### Features

* MoodleMucAdapter replaces CacheSupportPsr16 ([7e15333](https://github.com/middag-io/middag-php-moodle/commit/7e15333adfec71d265fe1d2f02152c7c67b85ac6))
* refuse a facade base on the default slot at the first boot ([8688ffc](https://github.com/middag-io/middag-php-moodle/commit/8688ffc3f67a1956f1fb4c25e002be9ff91e8a77))
* report Moodle's raw environment hint to the framework when a kernel is created ([3cd2dc6](https://github.com/middag-io/middag-php-moodle/commit/3cd2dc603923e7c285f0fbee0f579bcfee07d29c))
* run the framework's library version guard at boot with a Moodle notice and status check ([9a5b9d5](https://github.com/middag-io/middag-php-moodle/commit/9a5b9d50a06bdbd09a8a9f66392a3a53dc4ced40))
* share the host props through a provider service and bind the violation key map ([118f2f3](https://github.com/middag-io/middag-php-moodle/commit/118f2f356874aa599a42b47ea515688d7c2ab02c))


### Bug Fixes

* apply forcelogin to a callback from the decided action, not the main request ([afccef9](https://github.com/middag-io/middag-php-moodle/commit/afccef99d3be7cc00d6dc2e1c2cfbb0450effbcd))
* apply forcelogin to a granted page decided for a callback ([bdc85ae](https://github.com/middag-io/middag-php-moodle/commit/bdc85ae869542a12bf3f70db73ca285cb0dc107f))
* bind the connection on the product's Model base as a lazy host entry ([9eaa0ec](https://github.com/middag-io/middag-php-moodle/commit/9eaa0ec716ea95b8602ef738a0f0f14618d7082e))
* build a refused token's answer after restoring the starting user ([8a8c2b4](https://github.com/middag-io/middag-php-moodle/commit/8a8c2b469583a141d69b1bacf7bbfae279503952))
* CapabilityDefinition renders archetypes without the Moodle runtime ([f3f2210](https://github.com/middag-io/middag-php-moodle/commit/f3f2210dda5b1ff6c8f5e9bcd719155cc280b977))
* delegate the privacy userlist requests to the repository and the providers ([321e8f8](https://github.com/middag-io/middag-php-moodle/commit/321e8f8ccfc2fcb6dc277d2af0f33e2f1a5be44a))
* **deps:** cap middag-io/framework below 2.0.0-rc.10 ([4619393](https://github.com/middag-io/middag-php-moodle/commit/46193933f69344cdacbc2d387a0a2422bf5aa780))
* escape the Inertia app id in the bootstrap markup ([4a192ef](https://github.com/middag-io/middag-php-moodle/commit/4a192efa46d187ee17e063868a2352747c9406b4))
* exempt a callback from CSRF when its decided action opts out of the sesskey ([fb4b31c](https://github.com/middag-io/middag-php-moodle/commit/fb4b31c78a1173eca553ea3f359cb91ac79d551a))
* **inertia:** drop blank flash messages, as the ui normalizes them ([ad0dc66](https://github.com/middag-io/middag-php-moodle/commit/ad0dc6666b5b6b8fc4eef6fc155bc2f902a07ecd))
* **inertia:** share the flash as a list of strings per level, as the ui rc.7 contract requires ([6ca131d](https://github.com/middag-io/middag-php-moodle/commit/6ca131d3242ea041ac7c6d133ced233e9faf22c6))
* **inertia:** share the sesskey as csrfToken, the camelCase key the ui rc.7 shared props require ([a0357e6](https://github.com/middag-io/middag-php-moodle/commit/a0357e6100871a83f551983093f137c7453275dd))
* interpolate the PSR-3 placeholders in the error log logger ([a4b9265](https://github.com/middag-io/middag-php-moodle/commit/a4b926533489119a0624841df7fcdf0107ed221a))
* keep argument values out of the ErrorLogLogger trace ([ba9f2ae](https://github.com/middag-io/middag-php-moodle/commit/ba9f2ae4dab9a9277bdc80f349c7acc161357ec3))
* keep each adhoc transport to its own task class and rows ([1acf824](https://github.com/middag-io/middag-php-moodle/commit/1acf82492983cea77c3c9fac486a6dc7bfcecab4))
* keep the cause when the library version guard fails ([ef70e67](https://github.com/middag-io/middag-php-moodle/commit/ef70e677b813e34d0e0dbb3479c5d61f8740770b))
* MoodleMucAdapter builds its area only through the MUC ([41ddf24](https://github.com/middag-io/middag-php-moodle/commit/41ddf24d670be28946e3901c4a5ca7ebf2166768))
* refuse a missing attachment and keep the mail pseudo-user deliverable ([70e1fa7](https://github.com/middag-io/middag-php-moodle/commit/70e1fa77ef344be99c5959b1005841f41d8f1228))
* refuse a suspended or nologin user before running a queued message ([ffc9d9a](https://github.com/middag-io/middag-php-moodle/commit/ffc9d9a4164dd634f298a0282b196f3fbc824e32))
* render Inertia through the framework listener with the product's configuration ([34ddb5f](https://github.com/middag-io/middag-php-moodle/commit/34ddb5f68aac1ddae9854f2ea51eb73f43dd5d78))
* resolve the native route's component without the Moodle 5.3 helper ([4e015a4](https://github.com/middag-io/middag-php-moodle/commit/4e015a44107b531abf1a3b2a1849e5cc686c70ec))
* restore the empty user after a queued message without logging in the admin ([29c5d6b](https://github.com/middag-io/middag-php-moodle/commit/29c5d6b6fce75ce42a7d056380d6d67ab281e0b7))
* show AutoExpireFlashBag messages once instead of requeueing them ([33aa679](https://github.com/middag-io/middag-php-moodle/commit/33aa67919080c4477135576d675e62244ee8b17c))
* take the CSRF opt-out from the decided action and extend the framework verifier ([6bfe014](https://github.com/middag-io/middag-php-moodle/commit/6bfe01431ce83dbf2080081d3f9b71f9fe98a648))


### Refactoring

* access and CSRF through the framework gate with the Moodle strategies ([f6d3942](https://github.com/middag-io/middag-php-moodle/commit/f6d39421daa506c39cb01ba21bbebf4566baf2de))
* apply the project's rector rules to the guard notice and its tests ([70d6495](https://github.com/middag-io/middag-php-moodle/commit/70d64956df5280ff06b0384be3f5270b82457463))
* apply the rector and style rules to the review fixes ([68425c6](https://github.com/middag-io/middag-php-moodle/commit/68425c62c0fb2158a38f989f56fb25bac225c9c7))
* build message and page URLs without UrlSupport::get ([2b6834d](https://github.com/middag-io/middag-php-moodle/commit/2b6834d7191e4b48666c1be9020babf20a539380))
* clear the facade cache before a kernel swap so the new override stays, and cover both swaps ([fb991f3](https://github.com/middag-io/middag-php-moodle/commit/fb991f363473cced1a04c88fd3492869e3faecca))
* dispatch through the framework's registrar without a PSR-14 branch ([8cdc174](https://github.com/middag-io/middag-php-moodle/commit/8cdc1741722cb2fd7ebc708d9d904e407af41946))
* drop MiddagProxy and the unused DiBridgeSupport probes ([2098a27](https://github.com/middag-io/middag-php-moodle/commit/2098a272a6ea62b0803a2712a71c1889940def43))
* drop the always-true login policy type check in decideForAction ([60c1d94](https://github.com/middag-io/middag-php-moodle/commit/60c1d943a2b53cc441cadf2c9088a35b39855580))
* drop the reflection-based facade slot check until the framework ships slotOf() ([dca6bc4](https://github.com/middag-io/middag-php-moodle/commit/dca6bc41ba8e2078d82c804b5dacb743627b9d3d))
* HttpFoundation entry, host emitter and native router bridge ([0c12d68](https://github.com/middag-io/middag-php-moodle/commit/0c12d68a81e8d42bdacb8ca36079e5496df36f4f))
* let the compile name a missing capability map and cover the bootstrap kit and its compiler passes ([acd336b](https://github.com/middag-io/middag-php-moodle/commit/acd336b4bfbee9dfdf3a51cbc8787e19b8aec105))
* Messenger adhoc transport, one-envelope task, failure transport and scheduled projection ([03a640e](https://github.com/middag-io/middag-php-moodle/commit/03a640e2494bd15477d08557165c3789d390f5c8))
* Moodle session storage, notification merge into flash and declared shared capabilities ([376f1a8](https://github.com/middag-io/middag-php-moodle/commit/376f1a8e59e09def41bc641dc1efd8837cbb10e3))
* one kernel per product with private services and a dumped container ([1d69635](https://github.com/middag-io/middag-php-moodle/commit/1d696352a10c007d7460ecdaf1a8440d44bf8f2d))
* persistence over the mutable query builder and the Moodle dialect contract ([62eb43d](https://github.com/middag-io/middag-php-moodle/commit/62eb43d73aa177f457b8f0264f23b7cd4031d1bc))
* privacy delegate that takes the product's kernel and lets failures propagate ([ba4e560](https://github.com/middag-io/middag-php-moodle/commit/ba4e5603b3ade87a0465b828e599647f5604cf8c))
* router over the framework route loader, controller bases on the framework bases ([aa528db](https://github.com/middag-io/middag-php-moodle/commit/aa528dbcc8894a0b454b111044f96ad168d47842))
* Symfony mail transport, Contracts translator and error log through the error listener ([d62095d](https://github.com/middag-io/middag-php-moodle/commit/d62095d1882500edaff2b2c29df41925d00a9810))


### Documentation

* name the shared csrfToken prop and say the shared props arrive with rc.11 ([1251eb9](https://github.com/middag-io/middag-php-moodle/commit/1251eb9dfd48edbd5f4081c437b021ba8033ba84))
* published contacts in the README; generic site name in a DTO test ([69bdd70](https://github.com/middag-io/middag-php-moodle/commit/69bdd705fd972ecf91b73aaffa50f11d6e21a6d0))
* record the rc.11 adoption in the ADRs and API-STABILITY ([159641b](https://github.com/middag-io/middag-php-moodle/commit/159641b5f59bc43e57020b2d98c1e2f0bda1f2a8))
* state the framework floor ^2.0.0-rc.10 in the requirements ([adece5e](https://github.com/middag-io/middag-php-moodle/commit/adece5eeba5a4b773f782986b4b37edbaffe5d59))
* state the supported behaviour of the new kernel, access, session and privacy surface ([b7d1662](https://github.com/middag-io/middag-php-moodle/commit/b7d1662954c77d0caaef41fb04c1b6a98730e8e7))
* support starts at 2.0.0; MoodleMucAdapter in the stability list ([5e929b4](https://github.com/middag-io/middag-php-moodle/commit/5e929b49e607728b17c108d7e026b2bc92afff95))

## [2.0.0-rc.12](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.11...v2.0.0-rc.12) (2026-12-03)


### Features

* **routing:** a route registered by hand without methods answers GET only ([8b1df3a](https://github.com/middag-io/middag-php-moodle/commit/8b1df3a1e1373fe86c0397df4456d20cd20abed4))
* **routing:** a route without methods answers GET only ([7063eec](https://github.com/middag-io/middag-php-moodle/commit/7063eecd0a1f6373b75d0b67bb1567fbc4ade339))

### Consumer impact

**Breaking**
- A `#[Route]` without `methods` answers `GET` only (and `HEAD`); any other method gets `405`. Before, it answered `GET` and `POST`. Routes that relied on GET+POST by default must declare methods: `methods: ['POST']`, or `['GET', 'POST']` when the same action also renders on `GET`.
- A route registered with `RouterInterface::register()` without methods answers `GET` only (and `HEAD`); before, it was open to every method. `register()` takes a new optional `array $methods = []` argument: routes registered by hand that take a `POST` or another method must pass it.
- A class that implements `RouterInterface` must add the parameter `array $methods = []` to `register()`.
- Routes that already declare their methods are unchanged.

## [2.0.0-rc.11](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.10...v2.0.0-rc.11) (2026-12-03)


### Bug Fixes

* check every request again on a shared controller ([75fe6a7](https://github.com/middag-io/middag-php-moodle/commit/75fe6a72aed5bfaffd841c6c27bc6279ac03c6d1))
* clear the API token and public marks outside the overridable reset hook ([e20990d](https://github.com/middag-io/middag-php-moodle/commit/e20990dfe2acd8ff6a1d7eaa116ebb8abe9d6ca0))

## [2.0.0-rc.10](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.9...v2.0.0-rc.10) (2026-12-03)


### Features

* name the widget parameter of renderFromWidget() $widget ([8564f58](https://github.com/middag-io/middag-php-moodle/commit/8564f5841471749992fd888d7191881205f5bf2d))


### Bug Fixes

* empty navigation without a bound registry and skip undefined host capabilities ([d2224d1](https://github.com/middag-io/middag-php-moodle/commit/d2224d1872d890695917a1d794f5434ed4ff9d16))
* keep answering 500 when the bound logger throws ([435f2a0](https://github.com/middag-io/middag-php-moodle/commit/435f2a0aef3df2db18b8c9af59829613667c040c))
* log server errors and show the debug page only with developer debugging ([4471e54](https://github.com/middag-io/middag-php-moodle/commit/4471e54c949696b715acb47d36b2975a2bc98d6c))


### Documentation

* registry binding, route methods, server error logging and the widget parameter ([07deb2e](https://github.com/middag-io/middag-php-moodle/commit/07deb2e12618fcf61a6c165a91b55ff1eca4239e))

## [2.0.0-rc.9](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.8...v2.0.0-rc.9) (2026-12-03)


### Features

* let the consumer name the message provider of MessageService ([3feff94](https://github.com/middag-io/middag-php-moodle/commit/3feff94f32c27102777dc3580400325f7061ec64))
* make AbstractBlock a public extension point ([a60a1b5](https://github.com/middag-io/middag-php-moodle/commit/a60a1b551e32def74cfde160da708a690db4c112))
* make HttpClientAdapter a public final class that consumers compose ([8e8552a](https://github.com/middag-io/middag-php-moodle/commit/8e8552a4605ae778cd50455ab3a28fea3b07c5cc))
* make NavbarService public and render only the consumer's menu items ([9396673](https://github.com/middag-io/middag-php-moodle/commit/93966732fcca2c7cc9a036b4962fb23e1d221ab8))
* map the duration units to the mform duration element and use the DateTime case ([63023a5](https://github.com/middag-io/middag-php-moodle/commit/63023a585de54d097397ed9fe74df02975ff3215))
* NavbarService takes a template context and the capability it checks instead of a health badge ([58558d5](https://github.com/middag-io/middag-php-moodle/commit/58558d5741aae060ea399682a00d692c2f8b097c))


### Bug Fixes

* AbstractBlock passes its attributes to the widget data ([1a159b3](https://github.com/middag-io/middag-php-moodle/commit/1a159b35edcebcdbd77728a193bcaa6ca99e37b2))
* escape multipart names and filenames and refuse CR, LF and NUL in part headers ([9b99804](https://github.com/middag-io/middag-php-moodle/commit/9b99804dcb5723fadf62e51899371854da789381))
* honour Moodle's proxy bypass, proxy type and blocked destinations on every redirect hop ([d27cc91](https://github.com/middag-io/middag-php-moodle/commit/d27cc91e0d38546647560f3046d64fde37136136))
* pin vetted addresses through SOCKS5, drop credentials on cross-origin redirects and keep the environment from skipping the Moodle proxy ([64112cb](https://github.com/middag-io/middag-php-moodle/commit/64112cbd97b4e6d898ace3b3e86ee7da0e247696))
* treat a URI as absolute only when it has an http or https scheme and a host ([2639880](https://github.com/middag-io/middag-php-moodle/commit/2639880e5bdc7c8c41f9ca7a67ebeaa12934e5f9))
* treat an environment proxy as a proxy, force IPv4 only after a resolution, refuse cross-origin bodies and ask plugin security helpers ([d4bc3b3](https://github.com/middag-io/middag-php-moodle/commit/d4bc3b32a22fbb510a4ebc2651063e7c71a9dca0))
* validate the message provider name of MessageService ([2c0449e](https://github.com/middag-io/middag-php-moodle/commit/2c0449ebad6d80c25bf7c542a5eac608ab036e4f))


### Refactoring

* make MessageService a readonly class ([d24c397](https://github.com/middag-io/middag-php-moodle/commit/d24c397030f4c4e22d2113948ddea17113408bc4))


### Documentation

* drop the release candidate from the outbound HTTP behaviour notes ([e760c37](https://github.com/middag-io/middag-php-moodle/commit/e760c3767ab7f2f119bf0e3ef2fa7c0ff37dc5ef))
* say that NavbarService does not filter the URLs of the consumer's items ([385672b](https://github.com/middag-io/middag-php-moodle/commit/385672b1b6333173e38ac145a847e3be3f823974))

## [2.0.0-rc.8](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.7...v2.0.0-rc.8) (2026-12-03)


### Features

* make the domain services and the transaction manager public composition roots ([aa37c93](https://github.com/middag-io/middag-php-moodle/commit/aa37c93a2282e9d33345163818642743ee03742a))

## [2.0.0-rc.7](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.6...v2.0.0-rc.7) (2026-12-02)


### Bug Fixes

* name the facade cache reset clearResolvedInstances, as the framework does ([faa19e1](https://github.com/middag-io/middag-php-moodle/commit/faa19e1ee59e5156517da319cf2c500185645522))


### Documentation

* add UPGRADING.md that starts at 2.0.0 ([73eb2ba](https://github.com/middag-io/middag-php-moodle/commit/73eb2ba7936e8a4ebb37258ebb7a84c54fe0abd3))

## [2.0.0-rc.6](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.5...v2.0.0-rc.6) (2026-12-02)


### Bug Fixes

* answer an API controller's refusals as JSON whatever the caller accepts, and show the gate's refusals with Moodle strings that keep its message in the debug info ([39afe4e](https://github.com/middag-io/middag-php-moodle/commit/39afe4e73ba08032bdc558b45ac1870c3ec8e4de))
* answer the gate's own refusals as Moodle refusals, and check CSRF on a public API route for a logged-in session ([3b9982c](https://github.com/middag-io/middag-php-moodle/commit/3b9982c1339693de1177df40483837459650cac6))

## [2.0.0-rc.5](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.4...v2.0.0-rc.5) (2026-12-02)


### Features

* align the kernel and the router contract with the WordPress adapter: swap(), isBooted(), register() and the HTTP kernel at `@api` ([9ee7f9e](https://github.com/middag-io/middag-php-moodle/commit/9ee7f9e3397fe748e4ed7d6adf00df50920e5925))
* give the host-facing names of the adapter neutral values and let the host name its hookfile ([0f3c41f](https://github.com/middag-io/middag-php-moodle/commit/0f3c41f67a76458d5f6e6a987f89d87ef727ff5c))
* make the concrete `@api` classes without a subclass final ([6491272](https://github.com/middag-io/middag-php-moodle/commit/64912720b9abb15c9722f99d1b1d8478d5283184))
* make the kernel the failed-module registry and name its methods for modules ([1f978a7](https://github.com/middag-io/middag-php-moodle/commit/1f978a73fc73b92e0a6bdcb1beac1556cb3a16df))
* move the backup steps provider contract to the internal surface and say what it does ([e9cfa4f](https://github.com/middag-io/middag-php-moodle/commit/e9cfa4f1d7fd836e012a9aa0c951c0188ac0e97a))
* move the plugin-aware URL generator to the internal surface ([4764816](https://github.com/middag-io/middag-php-moodle/commit/47648162ba681d00d68957790307f97d12d02628))
* name the instance id parameter of the capability setter as the framework does ([b1f7ac6](https://github.com/middag-io/middag-php-moodle/commit/b1f7ac6c8b4a01b4b06c24fb738907cadc090aa8))
* name the parameters of the `@api` methods in camelCase ([b0c7438](https://github.com/middag-io/middag-php-moodle/commit/b0c7438fc715864d3c1c16f9b4a223b0f8cecfd2))
* promote the controller bases, the security adapters and the facade base to `@api`, and make the security gates final ([4eaf00f](https://github.com/middag-io/middag-php-moodle/commit/4eaf00fcc9a2b68cf42be496d27bb88fff50a7d0))
* rename the Moodle capability checker to MoodleCapabilityChecker ([3e7844d](https://github.com/middag-io/middag-php-moodle/commit/3e7844d27d32908a1667781fa87ad10463f01047))


### Bug Fixes

* accept a web service token only for the external services the consumer declares ([8a1d0cd](https://github.com/middag-io/middag-php-moodle/commit/8a1d0cdd819560adbfe2ed13f9284f00e595327d))
* accept a web service token only on an entry point without Moodle cookies ([d3fc883](https://github.com/middag-io/middag-php-moodle/commit/d3fc8831e48a56b4b30de4c7952c095f0a39d72f))
* answer a browser refused by Moodle with the permission page or the login redirect ([664ba95](https://github.com/middag-io/middag-php-moodle/commit/664ba954b4af5d4053f3ab808724dd614b2b47dd))
* answer false for a capability the connection adapter does not know ([74df6ec](https://github.com/middag-io/middag-php-moodle/commit/74df6eca0a661fa958d57698a2aba61d26f70c6a))
* apply the login and capabilities a route declares in preHandle, before the action ([c897d21](https://github.com/middag-io/middag-php-moodle/commit/c897d2193054c3b4f6b431c6c57cd4665660592a))
* authenticate web service tokens through Moodle's own token authentication ([0551b15](https://github.com/middag-io/middag-php-moodle/commit/0551b15e7cb906b73f4f0b7199aa5d5c95a35833))
* check each requirement in the scope the framework resolves, and deny mixed sources ([4eeb53c](https://github.com/middag-io/middag-php-moodle/commit/4eeb53c3b6bc3576e7c08db8c246fa5aa5aca8ea))
* check string capabilities that no forwarded requirement covers ([5e72d84](https://github.com/middag-io/middag-php-moodle/commit/5e72d84ba4b8a625924dd4d8af9a9f034d6e1191))
* check the login of a route without redirecting, and send to the login page only a caller who can log in ([504bdb9](https://github.com/middag-io/middag-php-moodle/commit/504bdb998bf87d935817bbc7700ae7aed2153ece))
* database adapter keeps every row, refuses unconditional deletes and speaks PostgreSQL ([302ffb8](https://github.com/middag-io/middag-php-moodle/commit/302ffb8647a563008ce09a61dd0cef20696e846a))
* deny a capability check on a context that does not exist instead of failing with a server error ([bfe063b](https://github.com/middag-io/middag-php-moodle/commit/bfe063b97653bac34e730e1117db5e989b2e0f4e))
* deny a capability check whose context is given but resolves to no level ([e1ff330](https://github.com/middag-io/middag-php-moodle/commit/e1ff3304e85c540c74622ab6c8d03361dc39aaa4))
* deny a capability check whose context level is unknown instead of checking at system level ([4e18e67](https://github.com/middag-io/middag-php-moodle/commit/4e18e676d6ebb6e48a509b064d898fbb02f43a93))
* follow trait aliases of the action when refusing #[Auth] outside the adapter base ([22a5a3d](https://github.com/middag-io/middag-php-moodle/commit/22a5a3d57b260e1f45e39064ce9054f82510493d))
* kernel response headers replace the ones Moodle already queued ([d68a09e](https://github.com/middag-io/middag-php-moodle/commit/d68a09edf8662bb400a379ef67f92b3133fa6850))
* make preHandle final on the controller base and configure routes through a hook that runs before the gates ([86598aa](https://github.com/middag-io/middag-php-moodle/commit/86598aa53f29d65c22b2f8b73a4d99745d465548))
* make the Moodle entities final and keep their properties protected ([08c7d10](https://github.com/middag-io/middag-php-moodle/commit/08c7d10839dafbf5c86c4ef8199642a1781558e5))
* refuse #[Auth] on a controller that does not extend the adapter base ([60d9a76](https://github.com/middag-io/middag-php-moodle/commit/60d9a76005eabfb61ff42f24f2cb8deed83510a1))
* resolve a capability requirement given as a definition class and deny it when it cannot be resolved ([0093bcf](https://github.com/middag-io/middag-php-moodle/commit/0093bcfdc3bba4161d82382fda833eac52e44e7b))
* run preHandle once per request so building a form does not configure the route again ([59b5b9a](https://github.com/middag-io/middag-php-moodle/commit/59b5b9a7b213dec8ade3288e5712b102d032a47d))
* switch the session back to the previous user when Moodle refuses a web service token ([f2c68fb](https://github.com/middag-io/middag-php-moodle/commit/f2c68fb933fdc3bd75b7aa3ee47a5d6820f0dd79))
* take the login return URL from Moodle and send an Inertia visit to the login page with a full visit ([7333c5e](https://github.com/middag-io/middag-php-moodle/commit/7333c5eb8710e35bdca2c249184b63fa2be23127))


### Refactoring

* remove five unused internal traits ([e278f3c](https://github.com/middag-io/middag-php-moodle/commit/e278f3c6ff0d6fa02a5d19054eb1a3a19f49f392))
* remove Hook\AbstractExtendExtensions from the public surface ([2e7dba6](https://github.com/middag-io/middag-php-moodle/commit/2e7dba6b7ae681baedd289faa686ca68987b1cbe))


### Documentation

* align the README with the release candidate surface ([aaa95ad](https://github.com/middag-io/middag-php-moodle/commit/aaa95ad50fc44d464a6e92c1acbc24db1318ccc6))
* describe the API pipeline through configureRoute(), authenticateRoute() and completeRoute() ([8bc1d8f](https://github.com/middag-io/middag-php-moodle/commit/8bc1d8f18d539c81eb948e3c5a5badd36c966d34))
* describe the host plugin slot, the hookfile callback and the host context bridge in neutral terms ([bf4b509](https://github.com/middag-io/middag-php-moodle/commit/bf4b509e5133ba2aa117514383e06bc322161988))
* neutral wording in shipped docblocks and the real hookfile callback name ([5a23866](https://github.com/middag-io/middag-php-moodle/commit/5a2386611b2581dd9d090f5d1a464359ef2fcf69))
* scope the hookfile name to the site-level files and state the current sibling constraints ([d42d162](https://github.com/middag-io/middag-php-moodle/commit/d42d162f54e9b543c10cea141b1205e49821509d))
* state that only a null context means system level in the controller contract ([4121775](https://github.com/middag-io/middag-php-moodle/commit/41217757bac3d2ec0d091337e5c13f473fa85d64))
* state the 2.x version rule once and link the normative policy ([5f1ff15](https://github.com/middag-io/middag-php-moodle/commit/5f1ff157b0ebcc08b9a48f181726d6a2a5967f03))
* state the extension points, the second tier of host wrappers, parameter names, the enum kinds and that scanning src/ is unsupported ([3567808](https://github.com/middag-io/middag-php-moodle/commit/3567808229df34ea8ede3d5bd7846ad8a4339b30))
* state the shared-MAJOR rule alone in the agent guide and name the proprietary core ([0608630](https://github.com/middag-io/middag-php-moodle/commit/06086301025056ba35aaa4146469e326b5e27da4))

### Consumer impact

**Requirements**
- Requires `middag-io/framework` `^2.0.0-rc.4`. Capability requirements are checked in the scope the framework resolves (`CapabilityRequirement::scope()`): explicit options, then the definition, then the declaration scope, then `system`/0. A requirement whose context level and instance id come from different sources is denied with 403.

**Security**
- Page actions apply the login and capabilities their route declares before running, whatever they return. `preHandle()` is `final` on the controller base and runs once per request; route configuration moves to the new `configureRoute()` hook, which runs before the gates.
- A capability requirement given as a definition class is resolved and authorized; one that cannot be resolved is denied. A string capability that no forwarded requirement covers is checked too.
- The kernel refuses `#[Auth]` on a controller that does not extend the adapter's `AbstractController`, including an `#[Auth]` on a trait method aliased to the action.
- Web service tokens go through Moodle's own token authentication, are accepted only on an entry point that defines `NO_MOODLE_COOKIES` as true, and only for the external services the consumer lists in `AbstractApiController::acceptedTokenServices()` (none by default: an API served to tokens must override it). A refused token switches the session back to the user the request started with.
- A capability check on a context that does not exist, with an unknown context level, or with a context that resolves to no level answers 403.

**Browser and HTTP answers**
- In HTML, a capability refusal shows Moodle's permission page and a missing login redirects to the Moodle login page (return URL from Moodle). An Inertia visit that needs the login gets `409` with `X-Inertia-Location`. A logged-in caller who is refused gets `403`. JSON callers get the JSON error answers (401/403).
- Kernel response headers replace the ones Moodle already queued (`Set-Cookie` always appends).
- `AuthenticationInterface::requireLogin()` gains a third parameter, `bool $preventRedirect = false`; implementers must add it.

**Database**
- The connection adapter keeps every row in `fetchAll()`, refuses `delete()` with empty conditions (`MiddagPersistenceException`), speaks PostgreSQL (`LIMIT ALL OFFSET n`, `ON CONFLICT … DO UPDATE`), reports `Upsert` only on PostgreSQL and MySQL, and answers `false` for a capability it does not know. The engine probe proves this on PostgreSQL, MySQL and MariaDB.

**Contract (2.0 surface)**
- `@api`: `Http\Controller\AbstractController`, `Http\Controller\AbstractApiController`, `Security\Authentication`, `Security\Authorizer`, `Security\MoodleCapabilityChecker`, `Runtime\Facade\AbstractFacade` and `Http\MoodleHttpKernel`.
- `Security\Capability` is renamed `Security\MoodleCapabilityChecker`, without an alias.
- `final` on the concrete `@api` classes without a subclass, including `SettingsResolver`, `TaskSupport`, the security adapters and the Moodle entities. The extension points stay open: `Runtime\Kernel`, `SettingsSupport`, `NotificationSupport` and `ThemeSupport`; the other host wrappers are a second tier whose signatures may change in a minor.
- Parameter names of `@api` methods are part of the contract and follow camelCase; the Moodle-style ids (`$userid`, `$courseid`, `$contextid`, ...) keep their names.
- `MoodleHookfileLoader` defaults to `middaglib_hooks.php`: a host that ships `middag_hooks.php` must pass the name, or its hooks stop loading without an error.
- Renames without aliases: `Kernel::instance()` → `Kernel::swap()`, `Kernel::registerFailedExtension()`/`failedExtensions` → `registerFailedModule()`/`failedModules`, `UpgradeHelper::normalizeExtensionTypes()` → `renameTypes()`, `FileReference::middag()` → `forHostComponent()`, the privacy tag `'middag.privacy_provider'` → `ComponentContext::PRIVACY_PROVIDER_TAG` (`'privacy.provider'`). New: `Kernel::isBooted()`, `RouterInterface::register()`.
- Moved to `@internal`: `PluginAwareUrlGenerator`, `BackupStepsProviderInterface`. Removed: `Hook\AbstractExtendExtensions` and five unused internal traits.
- Capability definitions declare their scope with the keys `contextlevel` (level name) and `instanceid`.

**Known consumers:** the proprietary core adopts the renames, the hookfile name, the privacy tag, the scope keys and the `final` classes in its tests; the host plugin moves `preHandle()` overrides to `configureRoute()`, declares its token services and adds a cookie-less API entry point; the boilerplate registers `MoodleCapabilityChecker` and locks this release candidate.

**CI:** weekly `schedule` and `workflow_dispatch` runs; the highest jobs prove Symfony 8.2 and a job holds Symfony 8.1.

## [2.0.0-rc.4](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.3...v2.0.0-rc.4) (2026-11-25)


### Bug Fixes

* **schema:** derrubar os índices que cobrem a coluna antes de derrubar a coluna ([c474c03](https://github.com/middag-io/middag-php-moodle/commit/c474c031abee05e738c8a43e7283c39cf5bdfa05))
* **schema:** drop array_values calls PHPStan reads as no-ops ([69d15a4](https://github.com/middag-io/middag-php-moodle/commit/69d15a4b79ed9e78bb8a42d805c1659547df052f))
* **schema:** drop the indexes covering a column before dropping the column ([fb252fc](https://github.com/middag-io/middag-php-moodle/commit/fb252fcac13ca592d3e4f782474f755032c870e5))

## [2.0.0-rc.3](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.2...v2.0.0-rc.3) (2026-11-25)


### Bug Fixes

* compare autoload names case-insensitively and document every entry point ([aa910b9](https://github.com/middag-io/middag-php-moodle/commit/aa910b96f7537024d1d0b2a24a723a9fded35f70))
* refuse a second MIDDAG product configuring ComponentContext ([acc5513](https://github.com/middag-io/middag-php-moodle/commit/acc551304e09009b510fd501df3a1acdc7053a76))


### Documentation

* keep site-wide hooks non-fatal when a second product configures the adapter ([b185252](https://github.com/middag-io/middag-php-moodle/commit/b185252e8077681ea72e1e55258f1b0de863cabc))

### Consumer impact

- `ComponentContext::configure()` keeps its signature; its behaviour changes. The first configuration of the process stays: the same component and autoload function again is a no-op (autoload names compare case-insensitively), while another component, or the same component with another autoload function, throws `MoodleConfigurationException`. A rejected call leaves the configured state untouched.
- A Moodle site runs one plugin built on this adapter. Configure first in every entry point; code Moodle runs on every request (`lib.php`, site-wide hooks such as `after_config`) catches the exception, sets a local flag, logs one warning and skips the adapter (README, "One MIDDAG product per site").
- Test suites that configure several components in one PHPUnit process call `ComponentContext::reset()` before each new component. `reset()` is for test isolation only.
- No dependency range change.
- The version family is still frozen: until 2.0.0 only fixes land, released as `2.0.0-rc.N`.

## [2.0.0-rc.2](https://github.com/middag-io/middag-php-moodle/compare/v2.0.0-rc.1...v2.0.0-rc.2) (2026-11-25)


### Bug Fixes

* **user:** use the core user API to create and update users on Moodle 5.3+ ([c76b9aa](https://github.com/middag-io/middag-php-moodle/commit/c76b9aa3ff5c361024a147768917bac26040b04f))

### Consumer impact

- No `@api` change. `UserSupport::createUser()` and `UserSupport::updateUser()` keep their signatures, defaults and return values.
- On Moodle 5.3+ user creation and update use the core user API, `\core\user::create_user()` and `\core\user::update_user()`, instead of the functions Moodle 5.3 deprecated (`user_create_user()`, `user_update_user()`, MDL-82650). Moodle 4.5 to 5.2 keep the legacy functions.
- No dependency range change.
- The version family is still frozen: until 2.0.0 only fixes land, released as `2.0.0-rc.N`.

## [2.0.0-rc.1](https://github.com/middag-io/middag-php-moodle/compare/v1.25.1...v2.0.0-rc.1) (2026-11-25)


### Miscellaneous

* cut the first 2.0 release candidate ([757c0ad](https://github.com/middag-io/middag-php-moodle/commit/757c0ad9bab1f2a3388b0bd5c3fb5f44ef331c94))

### Consumer impact

- No PHP API change since 1.25.1: `src/` is that of 1.25.1.
- Requires `middag-io/framework` and `middag-io/ui` `^2.0.0-rc.1`. Neither candidate changes a PHP API or the wire since framework 1.25.1 and ui 1.15.0.
- This is a release candidate. Composer installs it only when the root project allows the `rc` stability (for example `minimum-stability: dev` with `prefer-stable: true`) and the constraint names it, such as `^2.0.0-rc.1`. A root that does not allow prereleases stays on 1.x until 2.0.0.
- 2.0.0 is the first supported release, and the cut from the unsupported 1.x line is clean: there is no deprecation cycle. A 1.x consumer applies the consumer impact entries of this changelog up to 1.25.1. The last breaking ones are 1.23.0 (the shared `errors` prop is `FormErrors`/`FormErrorBags`, field errors use the ui `FieldMessage` form) and 1.24.0 (`ThemeSupport::buildTheme()` removed).
- Depend only on `@api` types, as `API-STABILITY.md` states, and require `middag-io/moodle` with `^2.0` once 2.0.0 is final.
- From this candidate the version family is frozen: until 2.0.0 only fixes land, released as `2.0.0-rc.N`.

## [1.25.1](https://github.com/middag-io/middag-php-moodle/compare/v1.25.0...v1.25.1) (2026-11-24)


### Bug Fixes

* build the transaction rollback exception with five arguments ([77df274](https://github.com/middag-io/middag-php-moodle/commit/77df274f04cdbdf49b7a28219c697337b29e8cf8))
* clear the PHPStan baseline entries that flagged real code issues ([5d008bb](https://github.com/middag-io/middag-php-moodle/commit/5d008bbcc04422bb5fa05bf2fa0d4a42fbde274d))

### Consumer impact

- None; internal fixes only, no `@api` or dependency range change.


## [1.25.0](https://github.com/middag-io/middag-php-moodle/compare/v1.24.1...v1.25.0) (2026-11-24)


### Features

* support PHP 8.6 ([c8899b4](https://github.com/middag-io/middag-php-moodle/commit/c8899b40692b61570baa99f3bbf45644848ecdc7))


### Documentation

* list the PHPStan ceiling script in the agent guide ([a546416](https://github.com/middag-io/middag-php-moodle/commit/a54641653af9af0b24ab3be20a3c6d3000e26c17))

### Consumer impact

- None; PHP 8.6 is now tested. The floor stays PHP 8.3 and no `@api` or dependency range changed.

## [1.24.1](https://github.com/middag-io/middag-php-moodle/compare/v1.24.0...v1.24.1) (2026-11-24)


### Documentation

* **output:** state the navbar docs/support omission inline ([4fa6131](https://github.com/middag-io/middag-php-moodle/commit/4fa6131d6946bc57f743cb9a4980ec30b4425a5d))

### Consumer impact

- None. Comment-only change in `NavbarService`; no `@api` change, no behavior change, no dependency range changed.

## [1.24.0](https://github.com/middag-io/middag-php-moodle/compare/v1.23.0...v1.24.0) (2026-11-23)


### Features

* remove ThemeSupport::buildTheme() ([f4e4da1](https://github.com/middag-io/middag-php-moodle/commit/f4e4da1a186a28921378b09981d493bdbecdd165))


### Documentation

* record the PHPStan baseline as accepted debt ([6e50e28](https://github.com/middag-io/middag-php-moodle/commit/6e50e28017d97bc7b61fc1c1e35d2d25a0045bb1))

### Consumer impact

- `ThemeSupport::buildTheme()` is removed (`@api`, pre-2.0, shipped as a MINOR). Build the theme prop through `InertiaSharedProps` (`SharedTheme`); to read the parts directly, call `ThemeSupport::getBrandColor()` and `ThemeSupport::isInheritanceEnabled()`. A subclass that overrode `buildTheme()` keeps working and can drop the override.
- No dependency range changed.

## [1.23.0](https://github.com/middag-io/middag-php-moodle/compare/v1.22.0...v1.23.0) (2026-11-23)


### Features

* adopt ui 1.14 error contracts in the Moodle adapter ([be7bf13](https://github.com/middag-io/middag-php-moodle/commit/be7bf13ec4af08ac3ed204dd8507037548cc5c09))

### Consumer impact

- Requires `middag-io/ui ^1.14` and `middag-io/framework ^1.24`.
- The shared `errors` prop comes from the framework's single reader `FlashBag::pullErrors()`: a `FormErrors` map, or `FormErrorBags` when the request named an error bag. It is always a JSON object (`{}` when empty).
- `MformRenderer` shows a field error given as a ui `FieldMessage` (or its array form) by its `message`, alone or inside a list.

## [1.22.0](https://github.com/middag-io/middag-php-moodle/compare/v1.21.1...v1.22.0) (2026-11-23)


### Features

* answer index introspection in XmldbSchemaAdapter ([b864e9d](https://github.com/middag-io/middag-php-moodle/commit/b864e9d1689ee8fde13814ca7d50e14270c4b34d))


### Documentation

* match the README ranges to framework 1.22 and ui 1.13 ([8d5e93f](https://github.com/middag-io/middag-php-moodle/commit/8d5e93f343d2a54e124e8ef82649ce0f2a5b7993))

### Consumer impact

- New `XmldbSchemaAdapter::indexExistsOnColumns(string $table_name, array $columns): bool`: true when the table has an index of any name or uniqueness over exactly the given ordered column list. It reads `moodle_database::get_indexes()`, because `find_index_name()` ignores column order.
- The `XmldbSchemaAdapter` constructor takes an optional `?moodle_database $db = null` (falls back to the host global `$DB`). Additive; existing callers are unchanged.
- Required by the next framework minor, which adds the method to `SchemaBuilderAdapterInterface` and declares `middag-io/moodle <1.22` as a conflict.

## [1.21.1](https://github.com/middag-io/middag-php-moodle/compare/v1.21.0...v1.21.1) (2026-11-23)


### Documentation

* add enum evolution policy and fix stale AGENTS notes ([ec6a6b3](https://github.com/middag-io/middag-php-moodle/commit/ec6a6b3708d1f5a834b7dcd9646dc930c2019461))

### Consumer impact

None. Docs only: API-STABILITY now states the enum evolution policy (control enums vs open enums) and AGENTS.md drops stale notes.

## [1.21.0](https://github.com/middag-io/middag-php-moodle/compare/v1.20.1...v1.21.0) (2026-11-23)


### Features

* share the UI contract value objects as Inertia shared props ([5c6b865](https://github.com/middag-io/middag-php-moodle/commit/5c6b86550fea2ae376295208cdcc692d78d5c717))


### Refactoring

* drop the extension alias hook from SettingsSupport ([eaf20ec](https://github.com/middag-io/middag-php-moodle/commit/eaf20ec19cedaaaacb45aca4ca56164441f58140))

### Consumer impact

Requires `middag-io/ui` ^1.13 and `middag-io/framework` ^1.22, and `@middag-io/react` ^0.48.0 on the client (envelope version `2`). Shared props are built from the ui value objects: the client no longer receives `version`, `brandColor` or `inherit`, the shared flash carries only `success`, `error`, `info` and `warning` strings, and a slot that resolves to null is omitted. The navigation registry returns a `NavigationTree` instead of an array. `SettingsSupport::extensionAliases()` is removed: drop any override of it.

## [1.20.1](https://github.com/middag-io/middag-php-moodle/compare/v1.20.0...v1.20.1) (2026-11-23)


### Documentation

* describe the shared-MAJOR family in the README ([564d95a](https://github.com/middag-io/middag-php-moodle/commit/564d95af3b1cb5e62c9d507e1fd47d6bdbca1d59))
* say which PHP the Moodle 5.x cells install in CI ([113ea73](https://github.com/middag-io/middag-php-moodle/commit/113ea73e7d490ca446b97654949abf9b2be659b2))

### Consumer impact

No consumer impact: documentation-only release.

## [1.20.0](https://github.com/middag-io/middag-php-moodle/compare/v1.19.1...v1.20.0) (2026-11-23)


### Features

* **inertia:** drop the legacy session flash read path ([feace10](https://github.com/middag-io/middag-php-moodle/commit/feace10d7909bdc92751b32218f8e7aadd082fbf))


### Bug Fixes

* keep the PHPStan baseline entry that older Moodle stubs still need ([657cc36](https://github.com/middag-io/middag-php-moodle/commit/657cc3692874d41884741b47d2acbc520c2f9ce4))


### Documentation

* align SECURITY.md with the family security policy ([02d5b93](https://github.com/middag-io/middag-php-moodle/commit/02d5b9386c04d589ff19aa02d387df96ceedd70a))
* apply the version-family support policy ([7b5c9a3](https://github.com/middag-io/middag-php-moodle/commit/7b5c9a3f6d5ea45e8cffd7df377e8624a0fcf2af))
* drop the private docs repo reference from AGENTS.md ([9971f2e](https://github.com/middag-io/middag-php-moodle/commit/9971f2e96e3776da7cfc6d00c152b33848f5fc45))
* state the 3.0 platform floor intent ([2dc7f65](https://github.com/middag-io/middag-php-moodle/commit/2dc7f654a771a4cefac00977d7d2ef17895978a6))
* use the real composer package name in SECURITY.md ([74fc4c3](https://github.com/middag-io/middag-php-moodle/commit/74fc4c3b7120a152b513f55ba8a7e6f3c5ff4e66))


### Consumer impact

* The legacy `$SESSION->middag_flash_*` read path in `InertiaSharedProps` is removed. Only the framework FlashBag now feeds the `flash` prop. No known writer of the legacy keys exists in the plugin clones.
* `SettingsSupport::extensionAliases()` is intentionally kept in this release.
* Maintenance only, no consumer action: a new lowest dependencies CI cell and `ApiStabilityTagTest`, a PHPStan baseline reduction, docs and policy text updates, `SECURITY.md`, and the Engines workflow is now path-filtered on pull requests.

## [1.19.1](https://github.com/middag-io/middag-php-moodle/compare/v1.19.0...v1.19.1) (2026-11-17)


### Bug Fixes

* **navbar:** host names the settings section, library never guesses ([7e1c735](https://github.com/middag-io/middag-php-moodle/commit/7e1c735c4814bb01da8fd175c447751d030e2e61))
* **navbar:** host names the settings section, library never guesses ([722bdd8](https://github.com/middag-io/middag-php-moodle/commit/722bdd840565a8fa6b39681048db8d04f6873b59))

## [1.19.0](https://github.com/middag-io/middag-php-moodle/compare/v1.18.0...v1.19.0) (2026-11-17)


### Features

* **message:** raise EmailNotSentException when Moodle refuses an e-mail, and stop substituting placeholders in email() ([7d6c249](https://github.com/middag-io/middag-php-moodle/commit/7d6c2496eab8ddfe11dfeec0b702d6903ee84d5a))

## [1.18.0](https://github.com/middag-io/middag-php-moodle/compare/v1.17.2...v1.18.0) (2026-11-16)


### Features

* forward the full request through RouterBridgeSupport::proxyRequest ([e6abd1a](https://github.com/middag-io/middag-php-moodle/commit/e6abd1a2714cdc2f9503f5daf4b5a67f93c98d87))


### Bug Fixes

* forward the raw path so the framework router decodes it once ([ebe5dc0](https://github.com/middag-io/middag-php-moodle/commit/ebe5dc0a7aaf12db3e36c910afbef3ff954e2655))
* match the raw path tail when Slim decoded the path twice ([f4a2b04](https://github.com/middag-io/middag-php-moodle/commit/f4a2b04aa2a2608116af147d6f711d15dca07b58))
* rebuild proxied query params from the raw URI query string ([00f1c7d](https://github.com/middag-io/middag-php-moodle/commit/00f1c7dddfd93b8cd661f708dd9058486c0d3f73))
* recover form bodies Moodle's router empties before the proxy ([f9c034a](https://github.com/middag-io/middag-php-moodle/commit/f9c034a6fd76e7773d49bb1f6214c9c8f5f76988))


### Refactoring

* mark the DTOs and the DI bridge that [@api](https://github.com/api) types expose as [@api](https://github.com/api) ([46b5375](https://github.com/middag-io/middag-php-moodle/commit/46b5375d9be06edf6b1b455dd52606dbc333e9ac))
* type the container builder seam with RouterInterface ([12435ab](https://github.com/middag-io/middag-php-moodle/commit/12435ab0be7f6757ab555479467dc33fe14689ec))


### Documentation

* align the sibling library ranges with composer.json ([631cd86](https://github.com/middag-io/middag-php-moodle/commit/631cd8633455dc56dcec978a1d0bc7a941b66f0b))
* describe the server params proxyRequest rewrites precisely ([d18155d](https://github.com/middag-io/middag-php-moodle/commit/d18155df76ea76873cd55e3cde7ea0180f570808))
* drop private references and internal ids from the public repo ([c672491](https://github.com/middag-io/middag-php-moodle/commit/c67249154f2334284a9b064f110137f3b8f76302))
* list MariaDB among the supported database engines ([91d518a](https://github.com/middag-io/middag-php-moodle/commit/91d518acb11a964a4883b0b65858e8a2b2d58669))
* mark RouterBridgeSupport as public API ([a29561c](https://github.com/middag-io/middag-php-moodle/commit/a29561cc50c335acadb2e67bacbe9eef7730b7d6))
* name the Moodle versions the engines matrix installs ([7875699](https://github.com/middag-io/middag-php-moodle/commit/7875699f9b9f0c48a3e05972c51dc14946a65ce8))
* point security reports to security@middag.io ([85cfad0](https://github.com/middag-io/middag-php-moodle/commit/85cfad0228eeae5028630f2a02a5764a043203d2))
* state the engines the DbSupport SQL helpers are tested on ([4e7cc2e](https://github.com/middag-io/middag-php-moodle/commit/4e7cc2edca143fc43f902cf9b7a9af890be9f62b))
* state the r.php limits the router bridge cannot lift ([b40f96d](https://github.com/middag-io/middag-php-moodle/commit/b40f96d74ce4cbe33154ae0d65ac1eea3bde4ed1))
* translate the remaining Portuguese code comments to English ([11a6892](https://github.com/middag-io/middag-php-moodle/commit/11a68925b8c8e16b9f306a0af4dbb2563fe8c2ee))

## [1.17.2](https://github.com/middag-io/middag-php-moodle/compare/v1.17.1...v1.17.2) (2026-11-16)


### Documentation

* list every [@api](https://github.com/api) type in API-STABILITY ([115aa34](https://github.com/middag-io/middag-php-moodle/commit/115aa34ffb67bf0f43567a403cf0e14b42897ac2))

## [1.17.1](https://github.com/middag-io/middag-php-moodle/compare/v1.17.0...v1.17.1) (2026-11-16)


### Documentation

* align versioning docs with the family rules and add help ([12dde4b](https://github.com/middag-io/middag-php-moodle/commit/12dde4b83faf9e15a15f0e11a8d880bccdb9a62e))

## [1.17.0](https://github.com/middag-io/middag-php-moodle/compare/v1.16.1...v1.17.0) (2026-11-16)


### Features

* **deps:** drop the unused firebase/php-jwt requirement ([eb30618](https://github.com/middag-io/middag-php-moodle/commit/eb30618ee02a5dffeab99abd71aca26f61bd8c62))
* **form:** map the FileValue upload token to the Moodle draft area ([5c03ba3](https://github.com/middag-io/middag-php-moodle/commit/5c03ba3befd77eead7b33ee1d6c09188b07f0a1c))


### Bug Fixes

* **file:** load filelib before the draft area calls ([ae84f52](https://github.com/middag-io/middag-php-moodle/commit/ae84f5249bfdad3ee9166507bb98e348ce53ad56))
* **form:** keep only the submitted files when saving a draft area ([b99a59d](https://github.com/middag-io/middag-php-moodle/commit/b99a59dbc53ec4d597fb3dadc7cd637bc350643c))
* **http:** read the error page debug output without Request::get() ([36c17a6](https://github.com/middag-io/middag-php-moodle/commit/36c17a64d486acbf52a953f052ad2daa065adfca))


### Refactoring

* apply the PHP 8.3 Rector set ([f01fc98](https://github.com/middag-io/middag-php-moodle/commit/f01fc98f2d3629843b5ae1e62ebe46fd341e7401))
* **exception:** re-parent the adapter exceptions onto the framework family ([5acaae4](https://github.com/middag-io/middag-php-moodle/commit/5acaae422e081daa4f5a67cbb2fb7aed31832456)), closes [#86](https://github.com/middag-io/middag-php-moodle/issues/86)
* **settings:** remove the static SettingsResolver::resolveConfigKey() ([62af2c3](https://github.com/middag-io/middag-php-moodle/commit/62af2c352a55d6b19d7d8798d542cb6733d7cc4e)), closes [#87](https://github.com/middag-io/middag-php-moodle/issues/87)


### Documentation

* **db:** state the supported engines on the SQL helpers ([32676fb](https://github.com/middag-io/middag-php-moodle/commit/32676fb2c055a1f26d65848f71b7413e499a46c5))
* drop pre-v2 deadline text and UPGRADING.md ([b2a911f](https://github.com/middag-io/middag-php-moodle/commit/b2a911f725be9675ce7ed49060c68d063e395c5b))
* **routing:** point the proxy docblocks at MDL-017 ([5ce5315](https://github.com/middag-io/middag-php-moodle/commit/5ce531508258425697f8c98861d2163b220e33f0)), closes [#88](https://github.com/middag-io/middag-php-moodle/issues/88)
* state the middag-io/ui ^1.8 constraint in AGENTS.md ([7a31b06](https://github.com/middag-io/middag-php-moodle/commit/7a31b06cbbec717b2f7d1c6c6171a59e7fe7aed5))
* state the supported platform and point to the hub ([704e615](https://github.com/middag-io/middag-php-moodle/commit/704e615d7f10095ee48ab9e6053c2476c7123f4c))

## [1.16.1](https://github.com/middag-io/middag-php-moodle/compare/v1.16.0...v1.16.1) (2026-11-13)


### Bug Fixes

* **phpstan:** isentar a identidade perdida de admin_setting nos stubs 5.3 ([e5fe5fe](https://github.com/middag-io/middag-php-moodle/commit/e5fe5fe525ac09aa49550204131bd8cff26d381e)), closes [#106](https://github.com/middag-io/middag-php-moodle/issues/106)

## [1.16.0](https://github.com/middag-io/middag-php-moodle/compare/v1.15.1...v1.16.0) (2026-11-06)


### Features

* **http:** verifica sesskey por padrao em rotas nao idempotentes ([2837948](https://github.com/middag-io/middag-php-moodle/commit/283794852d5dae4e198a62fe4d255d3237d187dd))
* **http:** verifica sesskey por padrão em rotas não idempotentes ([7b61a1c](https://github.com/middag-io/middag-php-moodle/commit/7b61a1cf04cac5c027cdb0b7a746587c2765ebfd))


### Documentation

* align the versioning policy with the version family (ADR-032) ([de0eec9](https://github.com/middag-io/middag-php-moodle/commit/de0eec93332bd56755e809656c9ff4578d5bb30b))
* align the versioning policy with the version family (ADR-032) ([2a4ae4a](https://github.com/middag-io/middag-php-moodle/commit/2a4ae4a2817f6be64e2302806092ce2b908afc9f))
* **decisions:** correct MDL-017, MDL-015 and settings claims against code ([619afc5](https://github.com/middag-io/middag-php-moodle/commit/619afc5d3d0cab233690f3540d6fc0a7dc56d336))
* **decisions:** rewrite MDL records as architecture decisions ([3c2e9d4](https://github.com/middag-io/middag-php-moodle/commit/3c2e9d45ab44ce1d3d3a95c1949672a4a101dc5e))
* **decisions:** rewrite MDL records as architecture decisions ([c585f6b](https://github.com/middag-io/middag-php-moodle/commit/c585f6b9d0db6d33a3f12f32eea86f99ac27a9ee))
* tighten the 1.x break rule and the window notes ([2dcf70b](https://github.com/middag-io/middag-php-moodle/commit/2dcf70b7adf40b1014034b0b05489af5e9701b4d))

## [1.15.1](https://github.com/middag-io/middag-php-moodle/compare/v1.15.0...v1.15.1) (2026-09-16)


### Bug Fixes

* **task:** set component on adhoc tasks to stop debugging() noise ([26808d0](https://github.com/middag-io/middag-php-moodle/commit/26808d019d699f42d3ca1dff99fa90439b7407cf))
* **task:** set component on adhoc tasks to stop debugging() noise ([2da578d](https://github.com/middag-io/middag-php-moodle/commit/2da578d6db71a7dad16cc9c81e773a7b34df1bef))


### Miscellaneous

* **style:** fix dirname(__DIR__) pattern flagged by rector 2.6.7 ([1d8881b](https://github.com/middag-io/middag-php-moodle/commit/1d8881baace8adb25b41ded34a0f02e0a4d4cc04))

## [1.15.0](https://github.com/middag-io/middag-php-moodle/compare/v1.14.0...v1.15.0) (2026-08-28)


### Features

* **cron:** expose worker user-context lifecycle hooks ([1a95b18](https://github.com/middag-io/middag-php-moodle/commit/1a95b1844dec51e9fd56ba232950ee2bfd847e70))
* **cron:** expose worker user-context lifecycle hooks ([14d5f72](https://github.com/middag-io/middag-php-moodle/commit/14d5f727983ecc8972f7e98df7c606ec42043490))

## [1.14.0](https://github.com/middag-io/middag-php-moodle/compare/v1.13.2...v1.14.0) (2026-08-28)


### Features

* **bus:** serialize adhoc transport envelope via CommandSerializer ([6034e77](https://github.com/middag-io/middag-php-moodle/commit/6034e7725823933a6e7c442e41363c6e070ac440))
* **bus:** use CommandSerializer in MoodleAdhocTransport ([d9a31d2](https://github.com/middag-io/middag-php-moodle/commit/d9a31d219cbd9056ac5f5b30e019046b37495e94))

## [1.13.2](https://github.com/middag-io/middag-php-moodle/compare/v1.13.1...v1.13.2) (2026-08-27)


### Bug Fixes

* **support:** stop mapping Schedule::exclusive to a blocking key ([4d761e5](https://github.com/middag-io/middag-php-moodle/commit/4d761e599321a2889d11d4e24bbe58b54d96b3e4))
* **support:** stop mapping Schedule::exclusive to a blocking key ([e669f7e](https://github.com/middag-io/middag-php-moodle/commit/e669f7ed9492a2e0748a02a8495cf6f95634f96e))

## [1.13.1](https://github.com/middag-io/middag-php-moodle/compare/v1.13.0...v1.13.1) (2026-08-20)


### Bug Fixes

* **ci:** PHPUnitSetList::PHPUNIT_120 removido no rector 2.6, usa COMPOSER_BASED ([50a5988](https://github.com/middag-io/middag-php-moodle/commit/50a5988a84e2e50832c84dd6e6ed306e85ae96d6))
* **http:** lê conteúdo do resource antes de concatenar no body multipart ([62b550e](https://github.com/middag-io/middag-php-moodle/commit/62b550e6935bbb18b1d4264be007380591754d83))
* **http:** lê conteúdo do resource antes de concatenar no body multipart ([7b95e3d](https://github.com/middag-io/middag-php-moodle/commit/7b95e3df4bea37158211ffd46028e68c41be0762))

## [1.13.0](https://github.com/middag-io/middag-php-moodle/compare/v1.12.2...v1.13.0) (2026-08-06)


### ⚠ BREAKING CHANGES

* **settings:** SettingsNamingPolicy::DEFAULT_PREFIX muda de 'mdg_' para 'mdglib_'. Qualquer consumidor que não injeta um prefixo explícito passa a produzir/ler config keys sob 'mdglib_*' em vez de 'mdg_*'.

### Bug Fixes

* **inertia:** linka os stylesheets convencionais só quando existem ([0df9388](https://github.com/middag-io/middag-php-moodle/commit/0df9388ec3afd1abbb1803b39c6b9fa655ac3f4e))
* **inertia:** linka os stylesheets convencionais só quando existem ([028c175](https://github.com/middag-io/middag-php-moodle/commit/028c175631ed79aa0289edc6ccf6cafd0d22f85e))
* **settings:** prefixo default de SettingsNamingPolicy deixa de ser a marca MIDDAG ([58a4c77](https://github.com/middag-io/middag-php-moodle/commit/58a4c773eeddb8f5fcf1c409c13700347483e83d))


### Documentation

* canonical AGENTS.md, CLAUDE.md symlink (ADR-017) ([18a2ec8](https://github.com/middag-io/middag-php-moodle/commit/18a2ec81c182a9ab4f3351be14de2c03659f8aec))

## [1.12.2](https://github.com/middag-io/middag-php-moodle/compare/v1.12.1...v1.12.2) (2026-07-29)


### Bug Fixes

* **user:** gravar os campos customizados de perfil ao criar e ao atualizar usuario ([2b44dbe](https://github.com/middag-io/middag-php-moodle/commit/2b44dbed9e91daac7ea462a88301bcb68921246c))
* **user:** gravar os campos customizados de perfil ao criar e ao atualizar usuário ([af2c590](https://github.com/middag-io/middag-php-moodle/commit/af2c5908e3542b83b7e7723731919c375c6da1ce))

## [1.12.1](https://github.com/middag-io/middag-php-moodle/compare/v1.12.0...v1.12.1) (2026-07-29)


### Bug Fixes

* **http:** diz o que fazer quando o controller não tem container ([08acb9e](https://github.com/middag-io/middag-php-moodle/commit/08acb9ee80de4b1bb030423af60711e69bb09f43))


### Miscellaneous

* promove develop para main ([da57832](https://github.com/middag-io/middag-php-moodle/commit/da57832781ffe3c3d91500af31ac2c450f9f5c4c))

## [1.12.0](https://github.com/middag-io/middag-php-moodle/compare/v1.11.1...v1.12.0) (2026-07-29)


### Features

* **persistence:** SqlGenerator perde o braco do operador verbatim ([8bc2092](https://github.com/middag-io/middag-php-moodle/commit/8bc209283218ec454e4a3990e2055f89ca054366))
* **persistence:** SqlGenerator perde o braço do operador verbatim (core[#132](https://github.com/middag-io/middag-php-moodle/issues/132)) — PASSO 2 ([3660a6c](https://github.com/middag-io/middag-php-moodle/commit/3660a6c6761d65a1a0dafd9f10cae3be2fb77306))


### Bug Fixes

* **http:** expõe setTimeout() no HttpClientAdapter ([#53](https://github.com/middag-io/middag-php-moodle/issues/53)) ([cde3023](https://github.com/middag-io/middag-php-moodle/commit/cde3023a074ce01b32a67fee5af82aa9b128e540)), closes [#46](https://github.com/middag-io/middag-php-moodle/issues/46)
* **messaging:** remove hardcoded brand string from MessageService::NAME ([#55](https://github.com/middag-io/middag-php-moodle/issues/55)) ([f785195](https://github.com/middag-io/middag-php-moodle/commit/f78519501c2a92b70a3d7f5b985d9b6a0cd71b39))


### Documentation

* **decisions:** adiciona MDL-020 — política bundled×vendor ([#54](https://github.com/middag-io/middag-php-moodle/issues/54)) ([8bb1191](https://github.com/middag-io/middag-php-moodle/commit/8bb11916a002a42d84f02356362642e553dd826b)), closes [#63](https://github.com/middag-io/middag-php-moodle/issues/63)


### Miscellaneous

* **build:** cache do phpstan por repo, em vez do diretorio global da maquina ([47fecbf](https://github.com/middag-io/middag-php-moodle/commit/47fecbf5605f6a7f9601097040d380ae0383e1ad))
* sync develop para main — release 1.12.0 ([e1a891d](https://github.com/middag-io/middag-php-moodle/commit/e1a891dcbbc697942a1ee07ed5c6d6a69edacc6c))

## [1.11.1](https://github.com/middag-io/middag-php-moodle/compare/v1.11.0...v1.11.1) (2026-07-27)


### Bug Fixes

* **inertia:** drenar o FlashBag do framework e corrigir a URL de arquivo ([#50](https://github.com/middag-io/middag-php-moodle/issues/50)) ([6a4313a](https://github.com/middag-io/middag-php-moodle/commit/6a4313a438901be095b186e7a754f9ce3afee8ef))


### Refactoring

* aplica as regras novas do rector 2.5.8 ([#51](https://github.com/middag-io/middag-php-moodle/issues/51)) ([64e5fa3](https://github.com/middag-io/middag-php-moodle/commit/64e5fa3ee2f95ec50215d63318f7e4e459572fe6))

## [1.11.0](https://github.com/middag-io/middag-php-moodle/compare/v1.10.0...v1.11.0) (2026-07-25)


### Features

* **api:** promote the composition-root symbols core consumes to [@api](https://github.com/api) ([5fc30d9](https://github.com/middag-io/middag-php-moodle/commit/5fc30d9ee0f1898ad760646186e209e89d457c78)), closes [#45](https://github.com/middag-io/middag-php-moodle/issues/45)

## [1.10.0](https://github.com/middag-io/middag-php-moodle/compare/v1.9.0...v1.10.0) (2026-07-24)


### Features

* **runtime:** expose kernel method to return responses ([d6006af](https://github.com/middag-io/middag-php-moodle/commit/d6006afc53a027eb77054be3f0f9f15e8891b587))
* **support:** extract brandCssVariable() seam in ThemeSupport ([1ca0980](https://github.com/middag-io/middag-php-moodle/commit/1ca0980bda93ba098a91b608a2416a362cb7ec3c))
* **support:** extract defaultMessageName() seam in NotificationSupport ([8e1d0a1](https://github.com/middag-io/middag-php-moodle/commit/8e1d0a1866a7b23eda17217199cc4aa40868b935))


### Bug Fixes

* **database:** drop xmldb index by field-set so column drop succeeds ([f8ac931](https://github.com/middag-io/middag-php-moodle/commit/f8ac931e26be6bc4d88e25386e877d87ebefa887))
* **support:** adopt the release patch digit and type bad compare operators ([1efc960](https://github.com/middag-io/middag-php-moodle/commit/1efc9600fd32af72eba822a95965040e3487adbc))
* **support:** apply role exclusions to course-context role options ([5f75e50](https://github.com/middag-io/middag-php-moodle/commit/5f75e509f00a02b994bd9cb0e3644a3994eea0ac))
* **support:** correct CohortSupport getCohorts docs and getMembers logging ([608ed3b](https://github.com/middag-io/middag-php-moodle/commit/608ed3b9c570836a717b5ceffe5e8043fb28d00d))
* **support:** correct CompetencySupport evidence action constants ([173eb0c](https://github.com/middag-io/middag-php-moodle/commit/173eb0cc431057208452df70425346127189091c))
* **support:** correct notification message format and unread-count scope ([9c85c7f](https://github.com/middag-io/middag-php-moodle/commit/9c85c7f7e30f6ab2ec67702d24b2742051158989))
* **support:** correct site courseid and default capability check in CalendarSupport ([f5ea23f](https://github.com/middag-io/middag-php-moodle/commit/f5ea23f56d20ac3ba6c89645da9e99db35020a54))
* **support:** default LockSupport maxlifetime to a safe 24h ([40cb9c1](https://github.com/middag-io/middag-php-moodle/commit/40cb9c19d1c91825b90f11618a3824d4f1262b14))
* **support:** default OutputSupport::notification to a real info type ([4637e5c](https://github.com/middag-io/middag-php-moodle/commit/4637e5cf93ddf88d4715ef2da44eb4035cbb6479))
* **support:** degrade gracefully when a category context is missing ([d18312c](https://github.com/middag-io/middag-php-moodle/commit/d18312cc2ef661b9b578a284391a9a7bdd99b904))
* **support:** delegate resetScheduledTasks to the host reset API ([b0778a2](https://github.com/middag-io/middag-php-moodle/commit/b0778a2aba044e3e59eb0b1cf64bbe58bd8fc197))
* **support:** disambiguate UserFieldSupport id vs shortname by type ([2edbccd](https://github.com/middag-io/middag-php-moodle/commit/2edbccd0a8aab18b4bb7afe990c072fb2a64940a))
* **support:** distinguish absent config from read failure in getters ([614cc8f](https://github.com/middag-io/middag-php-moodle/commit/614cc8fb591985eb5f20474aec944c64201a5161))
* **support:** document and pin null-deletes semantics of PreferenceSupport::set ([3829ca1](https://github.com/middag-io/middag-php-moodle/commit/3829ca1d201359d55b8a14bc1c1ffc9729d67d24))
* **support:** fall back to server timezone for unresolvable user ids ([a7040c4](https://github.com/middag-io/middag-php-moodle/commit/a7040c441283108ab21976b7be558b79386fe4dd))
* **support:** guard adminLoadNavigation against missing admin nodes ([8585210](https://github.com/middag-io/middag-php-moodle/commit/8585210399916e5ea5dd85b593dcb8dadcf02b8e))
* **support:** guard and disambiguate CheckSupport::getCheckResults ([f5f1d09](https://github.com/middag-io/middag-php-moodle/commit/f5f1d096d6dcf5d8694029ab18035b972f5351dd))
* **support:** guard event get_name() so one bad class can't kill the catalog ([1446183](https://github.com/middag-io/middag-php-moodle/commit/1446183a29455ea5bc66834e5c8ecd8c450d0578))
* **support:** guard the context lookup in getCourseWithContextidOptions ([0aec76d](https://github.com/middag-io/middag-php-moodle/commit/0aec76d2e82bd00c80d555161f98ee321a31060b))
* **support:** handle protocol-relative and case-differing URLs ([9c8726c](https://github.com/middag-io/middag-php-moodle/commit/9c8726c1451a153096fb3c0dae1ce3caac56bee9))
* **support:** honour deleteUser's bool contract for malformed records ([d35b908](https://github.com/middag-io/middag-php-moodle/commit/d35b908a2a4c3c0713dac1479e8174075c65db66))
* **support:** isolate DI export registration failures per id ([7cb0aa5](https://github.com/middag-io/middag-php-moodle/commit/7cb0aa539e9b6078249893435f07685106bc1585))
* **support:** keep core events whose static info throws, like plugin events ([18fc560](https://github.com/middag-io/middag-php-moodle/commit/18fc560c5d039ad8c4c7434f1b42b599bdae5c0d))
* **support:** let LockSupport misconfiguration fail loud ([33a8480](https://github.com/middag-io/middag-php-moodle/commit/33a8480eacef1694f870eaa62f8400bcad9941ec))
* **support:** make EnrolSupport enrolment selection and role grant correct ([66aabbe](https://github.com/middag-io/middag-php-moodle/commit/66aabbe6e85f272f62fbff28838ed008b248817a))
* **support:** make GroupSupport isMember unscoped and createGroup safe ([c789a6c](https://github.com/middag-io/middag-php-moodle/commit/c789a6c756e95d79a8503df44c232394c9bea91f))
* **support:** map completion criteria type int to its Moodle label ([09cc8f5](https://github.com/middag-io/middag-php-moodle/commit/09cc8f57d1976d83664298955fca982f3c81a043))
* **support:** match teacher roles by archetype in RoleSupport ([cd247be](https://github.com/middag-io/middag-php-moodle/commit/cd247bed6aac579c4ed5b188c1e361c3b113595b))
* **support:** mirror the nullable delete_records contract in deleteRecords ([a37fa4d](https://github.com/middag-io/middag-php-moodle/commit/a37fa4d618f4481b2fb97d1395b59910b48d80a1))
* **support:** normalise AuthSupport::getAdmin false into null ([1f7893f](https://github.com/middag-io/middag-php-moodle/commit/1f7893f04686e105f30b906f1fd9b1dfd8b551e4))
* **support:** normalise int user ids in getConversationId ([d8a4725](https://github.com/middag-io/middag-php-moodle/commit/d8a4725cb4ee74406e0462e91c2d093037338926))
* **support:** normalise SessionSupport::sesskey false into empty string ([a7482a3](https://github.com/middag-io/middag-php-moodle/commit/a7482a37462215eb02acb990d78822131769408b))
* **support:** null-coalesce the site id in getSiteInfo ([9333897](https://github.com/middag-io/middag-php-moodle/commit/933389705de3aec109ec9105ff72eea52d1ddc74))
* **support:** preserve the scheme separator in UrlSupport::get ([3cc3225](https://github.com/middag-io/middag-php-moodle/commit/3cc3225e4244083c7cf56e39251f10fa8634170b))
* **support:** qualify every field in GradeSupport::getGrade select ([857b272](https://github.com/middag-io/middag-php-moodle/commit/857b272da5d62e18c782baae408ad6c44c30c90a))
* **support:** read/write all custom fields regardless of visibility ([b18f5c0](https://github.com/middag-io/middag-php-moodle/commit/b18f5c069d3d5c6b4e495af56d080a92c1c6a88c))
* **support:** reindex getEventsByLevel so it stays a JSON array ([ca6c094](https://github.com/middag-io/middag-php-moodle/commit/ca6c0942b1a30aa35b5743b0ac44c622cae5f78a))
* **support:** replace hardcoded framework-&gt;core remap with extension-alias seam ([301045e](https://github.com/middag-io/middag-php-moodle/commit/301045eaf3a6407b7b26132e4dcc45998f3b0f17))
* **support:** report only configured exports from DiBridgeSupport ([4a25608](https://github.com/middag-io/middag-php-moodle/commit/4a25608fd32cb45c17c5ac0f0e9315baa8403963))
* **support:** report partial bulk-cache failures from setMany/deleteMany ([e7077f9](https://github.com/middag-io/middag-php-moodle/commit/e7077f92120a857b8417134d8761671bbb3ddb78))
* **support:** resolve getStringOrIdentifier component from context ([98175e1](https://github.com/middag-io/middag-php-moodle/commit/98175e183d03fda731231386105e249507fda601))
* **support:** respect the completion enablement cascade in getCmTracking ([8f04a45](https://github.com/middag-io/middag-php-moodle/commit/8f04a4593109e4c71f72ef1e847e34ebd1c8e326))
* **support:** return real preferences from PreferenceSupport::getAll ([04e04e3](https://github.com/middag-io/middag-php-moodle/commit/04e04e3d11e6e917cf679ec624d50da2d94e314b))
* **support:** return stored false/null from the PSR-16 cache adapter ([53989df](https://github.com/middag-io/middag-php-moodle/commit/53989df7c36126c1d7a5fce57023a4799a494254))
* **support:** return the logged-in user from completeUserLogin ([998bdbb](https://github.com/middag-io/middag-php-moodle/commit/998bdbbe5914b42473b681f6ba6c3206926fe3c9))
* **support:** reuse a disabled manual enrol instance instead of duplicating ([0af923e](https://github.com/middag-io/middag-php-moodle/commit/0af923e40e1d367f0cb0fa6b5dc8a15b1df807fe))
* **support:** route CourseSupport::getCourseUrl id through sectionid ([b237e99](https://github.com/middag-io/middag-php-moodle/commit/b237e9952166ac46d4ff8b2d196f0728748cdd37))
* **support:** serve stored falsy values from CacheSupport helpers ([2e749a2](https://github.com/middag-io/middag-php-moodle/commit/2e749a2169e1d62590cf3375d8c090162d56395c))
* **support:** set the calendar repeat flag so recurring events persist ([7a14ccb](https://github.com/middag-io/middag-php-moodle/commit/7a14ccbca9d24c3c0b267e10c347cb725b15e735))
* **support:** stop over-stripping trailing s in capability suffix ([314a5d3](https://github.com/middag-io/middag-php-moodle/commit/314a5d3c4746c0ba2842cf32a55635c5d5396e98))
* **support:** trace mapping failures in FileSupport typed getters ([b30129c](https://github.com/middag-io/middag-php-moodle/commit/b30129c46c3d11079f2eaaf9cd58841e5b64bc48))
* **support:** validate the theme brand color before CSS interpolation ([dd97dbf](https://github.com/middag-io/middag-php-moodle/commit/dd97dbfec6d0ddc1b5d8f4ae9d2e4dd3fb946235))


### Refactoring

* **support:** reference Moodle DI classes via strings in DiBridgeSupport ([117f1d7](https://github.com/middag-io/middag-php-moodle/commit/117f1d70248ce3f14ed4e40b373e8bd7a333deec))


### Documentation

* reformat MDL-001..019 to MADR-compact, extract REF to docs-middag-dev ([0ca992e](https://github.com/middag-io/middag-php-moodle/commit/0ca992e7d8a6d3e5d369536d23dd64441f27fb32))
* **support:** call out the overloaded null return of LockSupport::execute ([e29c7cc](https://github.com/middag-io/middag-php-moodle/commit/e29c7cc943c317ca44c16b17070d2a7d83512835))
* **support:** correct the buildUserSubquery docblock parameters ([fb3275f](https://github.com/middag-io/middag-php-moodle/commit/fb3275f01b3dff4150a25a80f14fa4e26c3c1fc1))
* **support:** document getString's core default, distinct from get() ([5d52755](https://github.com/middag-io/middag-php-moodle/commit/5d527558788f68b851b603e481c4d129613ee879))
* **support:** stop overclaiming a live codegen caller in TaskDefinitionBuilder ([19a7ff1](https://github.com/middag-io/middag-php-moodle/commit/19a7ff1e2ed78fb7059a64c54117a4516e374ddf))
* **support:** update VersionSupport examples to the real API ([b9d744a](https://github.com/middag-io/middag-php-moodle/commit/b9d744a9b8e788fdb98b34fef693a8f8db98944d))

## [1.9.0](https://github.com/middag-io/middag-php-moodle/compare/v1.8.0...v1.9.0) (2026-07-16)


### ⚠ BREAKING CHANGES

* **domain:** EnrolSupport::enrolUser() no longer defaults roleid — pass it explicitly or use EnrolmentServiceInterface::enrol(). GroupSupport::addUserInGroup() is removed; use GroupServiceInterface::addUserToGroup().
* **database:** Middag\Moodle\Database\Contract\TransactionManagerInterface is removed; use Middag\Framework\Database\Contract\TransactionManagerInterface instead.

### Bug Fixes

* **shared:** use E_ALL for the no-host DEBUG_DEVELOPER fallback ([580e3a3](https://github.com/middag-io/middag-php-moodle/commit/580e3a37ba70c38fd57ba3ccd512ccf95477a6af))
* **support:** drop legacy brand slug from message temp dir ([b899ba0](https://github.com/middag-io/middag-php-moodle/commit/b899ba05625f065f33e46e40dc8b406be0ca52ad))


### Refactoring

* **database:** consume framework query/transaction seams ([8cfd624](https://github.com/middag-io/middag-php-moodle/commit/8cfd624a39c89215c3619a6312d6b2cff9603195))
* **domain:** extract enrolment/group domain policy from supports ([58902f9](https://github.com/middag-io/middag-php-moodle/commit/58902f928064cc514f31ad1d81d53a0219f78d09))
* **domain:** move course-visibility predicate onto the Course entity ([856151b](https://github.com/middag-io/middag-php-moodle/commit/856151b69467ff46c3ce214a4ad9efaaad829270))
* **support:** adopt framework Shared/Util helpers ([c3e0348](https://github.com/middag-io/middag-php-moodle/commit/c3e0348290785215b32f53b9aeaaf3e84ca65108))


### Miscellaneous

* release moodle 1.9.0 ([e7fbcd9](https://github.com/middag-io/middag-php-moodle/commit/e7fbcd92cff9cd68bb1e43225d3b25f1104ab90b))

## [1.8.0](https://github.com/middag-io/middag-php-moodle/compare/v1.7.1...v1.8.0) (2026-07-15)


### Features

* **definition:** add LangDefinition for managed lang-file blocks ([e8c0482](https://github.com/middag-io/middag-php-moodle/commit/e8c0482676ff69ab0cf2a96e7f409ecba9db0bd8))
* **support:** complete the DbSupport delegation surface across Moodle 4.5-5.2 ([a79432c](https://github.com/middag-io/middag-php-moodle/commit/a79432c2dcbe7f2dc73895faaf868c671c96c655))


### Bug Fixes

* **definition:** keep the frankenstyle plugin name intact in event classnames ([4da30de](https://github.com/middag-io/middag-php-moodle/commit/4da30de3eb14a06d7522ab1f608baf3b1243b9ed))
* **enum:** align EventEdulevel backing values with the core event LEVEL_* constants ([713368b](https://github.com/middag-io/middag-php-moodle/commit/713368be675b7694b6dfada0a7a1a854ac0bc699))
* **shared:** keep DEBUG_DEVELOPER comparison opaque to per-stub analysis ([a9da3f3](https://github.com/middag-io/middag-php-moodle/commit/a9da3f31b818fb6d1c362cebaae8c3afc9c19803))
* **support:** adopt the rebuilt stubs and drop the deprecated section property ([b99ac11](https://github.com/middag-io/middag-php-moodle/commit/b99ac11cbef5b7cc2cf0309ac2ece35dbc87914a))


### Miscellaneous

* ignore the no-host phpunit cache directory ([f7f6f6f](https://github.com/middag-io/middag-php-moodle/commit/f7f6f6f2847a68885f1a98cc1e0b747bb3156e18))

## [1.7.1](https://github.com/middag-io/middag-php-moodle/compare/v1.7.0...v1.7.1) (2026-07-14)


### Bug Fixes

* **autoload:** release the classmap host-stub exclusion ([d740acf](https://github.com/middag-io/middag-php-moodle/commit/d740acf8c17191b60d6cc10d628634ee7749b4e3))

## [1.7.0](https://github.com/middag-io/middag-php-moodle/compare/v1.6.0...v1.7.0) (2026-07-09)


### ⚠ BREAKING CHANGES

* **moodle:** enum FQCNs moved and @api method names changed; product (local_middag) must rewire.

### Refactoring

* **moodle:** relocate Domain enums to per-concern Enum/ and camelCase method names (D-047) ([274332f](https://github.com/middag-io/middag-php-moodle/commit/274332fb2087166e20fdf1128cd0ea6f25c0e78d))


### Miscellaneous

* **deps:** raise framework floor to ^1.7 ([c53bdd9](https://github.com/middag-io/middag-php-moodle/commit/c53bdd9312b4614c907a339567832bd6c4bd42ed))

## [1.6.0](https://github.com/middag-io/middag-php-moodle/compare/v1.5.0...v1.6.0) (2026-07-09)


### ⚠ BREAKING CHANGES

* **runtime:** Middag\Moodle\Kernel\* FQCNs are gone; import Middag\Moodle\Runtime\* instead. Framework contracts (Middag\Framework\Kernel\*) are unaffected.

### Refactoring

* **runtime:** move Kernel namespace to Runtime ([fd5f6da](https://github.com/middag-io/middag-php-moodle/commit/fd5f6dafc6a5d7a42aa3f706be37c0b75ab29c42))


### Miscellaneous

* release moodle 1.6.0 ([957ec8f](https://github.com/middag-io/middag-php-moodle/commit/957ec8f54f668ac016c1888e9e566585c44e3219))

## [1.5.0](https://github.com/middag-io/middag-php-moodle/compare/v1.4.0...v1.5.0) (2026-07-09)


### ⚠ BREAKING CHANGES

* enum case names changed for SettingType, PermissionType, CapabilityRisk, CapabilityType, TextFormat, the 17 Domain/* enums and usages of the renamed middag-io/framework and middag-io/ui cases. Consumers referencing cases by name must update (values unchanged).
* the 22 settings DSL classes moved from Middag\Moodle\Settings\* to Middag\Moodle\Settings\Type\*. Consumers must update imports.
* **settings:** the @api base class Middag\Moodle\Settings\Setting was renamed to AbstractSetting (maintainer rename, folded into this commit); consumers subclassing or type-hinting Setting must update the import.
* drop pre-4.5 compat and stale product-era paths
* **settings:** move SettingType to Settings\Enum namespace

### Features

* move the 22 settings DSL classes to Settings/Type/ ([685e533](https://github.com/middag-io/middag-php-moodle/commit/685e5331ea3cb847fdcd6e55619b56f99e779e0a))
* rename all enum cases to strict PascalCase (PER-CS 2.0) ([916cd44](https://github.com/middag-io/middag-php-moodle/commit/916cd44fed4c7ea6325505f2909aa82fa6c5711b))
* **settings:** injectable naming policy + rename Setting to AbstractSetting ([3707962](https://github.com/middag-io/middag-php-moodle/commit/37079621afa4d0c3821937f9de4373e67f6d01f9))


### Refactoring

* drop pre-4.5 compat and stale product-era paths ([3c5af37](https://github.com/middag-io/middag-php-moodle/commit/3c5af37998722f2c4598e86a196602a8a30a1193))
* **settings:** move SettingType to Settings\Enum namespace ([7976153](https://github.com/middag-io/middag-php-moodle/commit/79761532fbf31efa79f2865e043380d5a76ccecf))


### Documentation

* **facade:** prove and document the bootless third-party facade seam ([4c805df](https://github.com/middag-io/middag-php-moodle/commit/4c805df04815698591e6eee97845f8fac130bae0))
* retire blocked-work backlog ([86b7348](https://github.com/middag-io/middag-php-moodle/commit/86b7348037cefed16d5ba78c6d1046867030268c))


### Miscellaneous

* **deps:** raise framework floor to ^1.5 ([8ee8003](https://github.com/middag-io/middag-php-moodle/commit/8ee800308ea2cd8193f71a16d70f592fff101f4c))
* **deps:** raise framework floor to ^1.6, ui to ^1.3 ([69624e5](https://github.com/middag-io/middag-php-moodle/commit/69624e5a73a975f5d23a7e323b4a593e61f9d001))
* **deps:** raise framework floor to ^1.6, ui to ^1.3 ([97bd8c2](https://github.com/middag-io/middag-php-moodle/commit/97bd8c2de8c3b8de0382772235f5de0bdcf0366e))
* release moodle 1.5.0 ([0dc0d8c](https://github.com/middag-io/middag-php-moodle/commit/0dc0d8c6d5dba36721a5532833a9fda6ae40d430))
* release moodle 1.5.0 ([a6c0502](https://github.com/middag-io/middag-php-moodle/commit/a6c0502449034c9e7a78f7ff0696fe6146f8a8f6))

## [1.4.0](https://github.com/middag-io/middag-php-moodle/compare/v1.3.0...v1.4.0) (2026-07-08)


### ⚠ BREAKING CHANGES

* normalize Moodle adapter structure

### Features

* **http:** honor per-requirement capability context from rich #[Auth] ([8eccb30](https://github.com/middag-io/middag-php-moodle/commit/8eccb30c9d5670ff2f559038d67922dbc2ad9aba))


### Bug Fixes

* **http:** resolve #[Auth] string context instead of degrading to SYSTEM ([718a8a0](https://github.com/middag-io/middag-php-moodle/commit/718a8a0f7f9251f78f4feef267bfa2a2a5421d28))


### Refactoring

* normalize Moodle adapter structure ([438a606](https://github.com/middag-io/middag-php-moodle/commit/438a606071d5c889e39307a6199ed46d855aaa5d))


### Miscellaneous

* **deps:** require middag-io/framework ^1.3.0 ([707e0dd](https://github.com/middag-io/middag-php-moodle/commit/707e0dda7f6d322bbf04fba2e090d74d03d075d9))
* release moodle 1.4.0 ([181cd95](https://github.com/middag-io/middag-php-moodle/commit/181cd9597b07ca387b9378c8b7aa7e6069f9be04))

## [1.3.0](https://github.com/middag-io/middag-php-moodle/compare/v1.2.3...v1.3.0) (2026-07-07)


### ⚠ BREAKING CHANGES

* **security:** `Middag\Moodle\Security\AuthService`, `Middag\Moodle\Security\Contract\AuthServiceInterface` and `Middag\Moodle\Settings\framework_config` are removed, and `AbstractApiController` no longer gates requests on an `api_enabled` setting. Consumers that relied on the adapter's JWT auto-login / support-login must migrate to the product auth (core + licensing SSO) and enforce any "API enabled" policy in their own controllers.
* **config:** Capability::middag() and Capability::is_middag() are removed. Use Capability::forHostComponent() and Capability::isHostComponent() instead; both derive the capability component from the configured ComponentContext, so the running host plugin must call ComponentContext::configure() during bootstrap (already a hard requirement of the adapter).

### Bug Fixes

* correct two bugs surfaced by coverage (AuthService default, MessagePermission bits) ([87fcabd](https://github.com/middag-io/middag-php-moodle/commit/87fcabdf4c5297f7d38d17921e2176620374c33b))
* **http:** repair vestigial concern traits and two active controller bugs ([8b5bcc0](https://github.com/middag-io/middag-php-moodle/commit/8b5bcc0f10bbc156a67fa786b6bd496e489a6c88))
* **support:** correct three Moodle API delegation bugs surfaced by coverage ([8a5d787](https://github.com/middag-io/middag-php-moodle/commit/8a5d787b0b29f9304ee1c7db53b6b3aa946936b9))
* **support:** repair Moodle 5.0 check action-link and completion reads ([457ca27](https://github.com/middag-io/middag-php-moodle/commit/457ca27cd29dd75f48a310509b9f5e9ea196ed1a))


### Refactoring

* **config:** derive host component paths and capabilities from ComponentContext ([b48bdcb](https://github.com/middag-io/middag-php-moodle/commit/b48bdcb2cfa92a7b602d8ef6b056f5c06fc9fb51))
* **kernel:** isolate the CLI fatal-boot path in a dedicated method ([1e4dbbe](https://github.com/middag-io/middag-php-moodle/commit/1e4dbbecb4d8d2eb1802d01b2d1019daa2b31d05))
* **persistence:** compile SQL conditions with an exhaustive match ([fca1013](https://github.com/middag-io/middag-php-moodle/commit/fca10133a63839a2b63af1e3a0ba869678c68e81))
* **security:** drop product auth and framework-config from the OSS adapter ([27db9c2](https://github.com/middag-io/middag-php-moodle/commit/27db9c281a444c6dbf23c33276f4e2c3f6e582fc))
* use PascalCase internal imports across the adapter ([487d6c4](https://github.com/middag-io/middag-php-moodle/commit/487d6c4689a5564a0ca4af046d813203280fd461))


### Documentation

* **backlog:** catalog residual unreachable guards after 98.62% coverage ([bf25282](https://github.com/middag-io/middag-php-moodle/commit/bf252824061b87a19d88be6cb64dba4aee72f3f6))
* **backlog:** record QG-MDL-03 unreachable guard lines as blocked ([4fde2c6](https://github.com/middag-io/middag-php-moodle/commit/4fde2c67e51e1fb76667e22c1eaaec143e35ad46))
* **readme:** drop removed PDF and outbox from the adapter surface ([a537e02](https://github.com/middag-io/middag-php-moodle/commit/a537e02ccde26ff8850f198d06567281f1f853aa))


### Miscellaneous

* **ci:** refresh stale registry and reusable-workflow comments ([f1e7f5f](https://github.com/middag-io/middag-php-moodle/commit/f1e7f5f6e386d60077c1083ca48aa598b91c68a4))
* **coverage:** exclude genuinely uncoverable artifacts from reports ([6b86e43](https://github.com/middag-io/middag-php-moodle/commit/6b86e4339d85eb2e0c90644fea8c9a0a606536a8))
* **dist:** export-ignore /bin from the distribution tarball ([d5756a0](https://github.com/middag-io/middag-php-moodle/commit/d5756a0ba0d04c7dbbcdd413506cd91d8b292696))
* promote develop to main (release 1.3.0) ([14bba1e](https://github.com/middag-io/middag-php-moodle/commit/14bba1e65cbbab33cbbd429b7fee93a30d0bb212))
* release 1.3.0 ([61a38db](https://github.com/middag-io/middag-php-moodle/commit/61a38dba26aa12eb40b993eb925b66039302ad67))

## [1.2.3](https://github.com/middag-io/middag-php-moodle/compare/v1.2.2...v1.2.3) (2026-07-05)


### Bug Fixes

* **filesystem:** reject ".." traversal in MoodledataFilesystem subdirectory ([207cbb2](https://github.com/middag-io/middag-php-moodle/commit/207cbb20b4aed10fdca3f0f887917e0fd6330250))
* **filesystem:** reject null byte in MoodledataFilesystem subdirectory ([8c1e99f](https://github.com/middag-io/middag-php-moodle/commit/8c1e99f8b5f6f2ed9015072d7ee174d4f42acedc))


### Documentation

* **api:** add API-STABILITY.md and link it from CONTRIBUTING ([4975ab7](https://github.com/middag-io/middag-php-moodle/commit/4975ab7325feb8b746eeab0899bcd0203f742bb1))
* **api:** tag remaining src types @api/[@internal](https://github.com/internal) ([c63738d](https://github.com/middag-io/middag-php-moodle/commit/c63738dc93627c5bf6a7278728d8e1adfa39317a))


### Miscellaneous

* **composer:** add keywords, homepage and support metadata ([ccb6e7a](https://github.com/middag-io/middag-php-moodle/commit/ccb6e7a189b61d7afac5fdc07f924749a7a2f35d))
* **deps:** declare reciprocal conflict on core &lt;1.2 (BUG7) ([4f1574a](https://github.com/middag-io/middag-php-moodle/commit/4f1574a43c2b6401c4088f2870db8b5c3db37706))
* **hooks:** accept the breaking-change marker in commit-msg ([21cc17a](https://github.com/middag-io/middag-php-moodle/commit/21cc17a24812e89a3adee28b11180f15255711ca))
* **phpstan:** drop dangling empty excludePaths key ([bf51166](https://github.com/middag-io/middag-php-moodle/commit/bf5116668c38a791f2cc0fd38fce8eb5b1149bb7))

## [1.2.2](https://github.com/middag-io/middag-php-moodle/compare/v1.2.1...v1.2.2) (2026-07-04)


### Bug Fixes

* **deps:** require firebase/php-jwt ^7.0 again ([00fa6ec](https://github.com/middag-io/middag-php-moodle/commit/00fa6ec734ff159d2ade9adbafba79b63bab89f3))
* **deps:** require firebase/php-jwt ^7.0 again ([f67747a](https://github.com/middag-io/middag-php-moodle/commit/f67747aea75fa0f5e24e33bc67f12e6a72e79d50))

## [1.2.1](https://github.com/middag-io/middag-php-moodle/compare/v1.2.0...v1.2.1) (2026-07-04)


### Bug Fixes

* **kernel:** run every reset callback before rethrowing the first failure ([29111e4](https://github.com/middag-io/middag-php-moodle/commit/29111e4f2d7318a957172abcc85443369c4fd726))

## [1.2.0](https://github.com/middag-io/middag-php-moodle/compare/v1.1.1...v1.2.0) (2026-07-04)


### Features

* **kernel:** chain product reset callbacks into the ContainerFactory boot seam ([d0d3568](https://github.com/middag-io/middag-php-moodle/commit/d0d3568782edd06bcba65dd35afa2d4d05fa187c))


### Bug Fixes

* **settings:** normalise PascalCase config enums and reject underivable slugs ([f131c0e](https://github.com/middag-io/middag-php-moodle/commit/f131c0e29d7776b4a67e2ec7e21237c89061aadf))


### Miscellaneous

* **deps:** allow firebase/php-jwt ^6.11 alongside ^7.0 ([77e20c3](https://github.com/middag-io/middag-php-moodle/commit/77e20c3a145518638bfd2d636eda603d0c80e3e6))

## [1.1.1](https://github.com/middag-io/middag-php-moodle/compare/v1.1.0...v1.1.1) (2026-07-03)


### ⚠ BREAKING CHANGES

* **pdf:** Middag\Moodle\Pdf\PdftkAdapter and the mikehaertl/php-pdftk dependency were removed. Consumers needing PDFTk must use the proprietary core package integration instead.
* **translation:** the local Middag\Moodle\Translation\TranslatorInterface port was removed. Consumers must depend on Middag\Framework\Translation\Contract\TranslatorInterface, and MoodleTranslator::trans(...) was replaced by get(string $key, string $component = '', array $params = []).
* **structure:** public class names and namespaces renamed; consumers must update imports (Middag\Moodle\Translation\Translator -> MoodleTranslator, Middag\Moodle\Kernel\MoodleHttpKernel -> Middag\Moodle\Http\MoodleHttpKernel, Definition short names now suffixed with Definition, Security\Service\AuthService -> Security\AuthService).

### Features

* **pdf:** remove the pdftk adapter from the oss surface ([d3260c8](https://github.com/middag-io/middag-php-moodle/commit/d3260c85885e0a03d793f713d3cc0a6de498f093))
* **translation:** wire the framework translator port ([e6a158c](https://github.com/middag-io/middag-php-moodle/commit/e6a158c529cd2ce0a107c1cfc95a0a5743c26156))


### Bug Fixes

* **kernel:** resolve host paths through the component registry ([414c2d7](https://github.com/middag-io/middag-php-moodle/commit/414c2d7c4b4c5381f12d856e256b8a57a1492f6a))


### Refactoring

* **structure:** apply oss-audit batch a renames ([1a711c4](https://github.com/middag-io/middag-php-moodle/commit/1a711c49fc3dcfba0f8466679a84a84be8156cbb))


### Documentation

* align versioning text with family 1.x policy and major control ([69b59e9](https://github.com/middag-io/middag-php-moodle/commit/69b59e9c5b4dcc048e9ca7f394fdb10afeef20fc))
* **claude:** rewrite agent guide in English for the post-audit layout ([4599ebe](https://github.com/middag-io/middag-php-moodle/commit/4599ebec99bd72393060a098fe15afe8e59f27b8))
* **contributing:** record the audit-consolidation patch exception ([46c07f6](https://github.com/middag-io/middag-php-moodle/commit/46c07f61fb2c502d8b3c4a4c62e8153123a75710))
* point boundary enforcement at the isolation guard test ([1285fc6](https://github.com/middag-io/middag-php-moodle/commit/1285fc6c7875bcfe37262e33d95a22bd5799f242))
* sibling framework path repo lives in the consumer root ([333f924](https://github.com/middag-io/middag-php-moodle/commit/333f92483ee0596b5888daa2f91333b02adce619))
* translate remaining Portuguese docblocks and comments to English ([e974e71](https://github.com/middag-io/middag-php-moodle/commit/e974e71b2ca1dc8b24355d3f017a5f6b8ed801dd))


### Miscellaneous

* **composer:** align runtime deps with actual src usage ([4ba3037](https://github.com/middag-io/middag-php-moodle/commit/4ba3037b2c8065e38eef8315ca2358fad123fd56))
* **composer:** align scripts with the canonical baseline ([5ef71b5](https://github.com/middag-io/middag-php-moodle/commit/5ef71b517571a379ae4462e2453e87397d5275bf))
* **dev:** add php 8.2 parse-level lint script ([aa9cb69](https://github.com/middag-io/middag-php-moodle/commit/aa9cb693a17c5b1f271ec4dd58422557e2339d5d))
* drop inert pre-major bump flags from release-please config ([f5177f5](https://github.com/middag-io/middag-php-moodle/commit/f5177f52482525a170d19201fac56776f7f9e41b))
* release 1.1.1 ([5fdb2e1](https://github.com/middag-io/middag-php-moodle/commit/5fdb2e19c3ea6f13785f1e04bf9751008213e447))

## [1.1.0](https://github.com/middag-io/middag-php-moodle/compare/v1.0.2...v1.1.0) (2026-07-03)


### ⚠ BREAKING CHANGES

* **structure:** most class namespaces moved; Enum\Visibility is now Domain\Course\CourseVisibility. Consumers must update imports.

### Features

* **filesystem:** add MoodledataFilesystem wiring the framework Filesystem port over dataroot ([f92e155](https://github.com/middag-io/middag-php-moodle/commit/f92e15588090c16c208f9d2f73e11a4d9b8a8b4e))
* **mail:** add MoodleMailer wiring the framework Mail port over email_to_user ([f476eab](https://github.com/middag-io/middag-php-moodle/commit/f476eabe57e5ac0373d9fd27fe7fa2bfac327d55))


### Bug Fixes

* **support:** cast ob_get_clean() before emptiness check ([c4ce752](https://github.com/middag-io/middag-php-moodle/commit/c4ce7527492780aeca86c4d9ac6de3d75bbdfde4))


### Refactoring

* **structure:** reorganize namespaces to host adapter layout ([5eaba06](https://github.com/middag-io/middag-php-moodle/commit/5eaba06d3cb2261096f4fd334b838ddbd6c68f2a))


### Miscellaneous

* **deps:** require middag-io/ui ^1.2 and middag-io/framework ^1.0.2 ([027007f](https://github.com/middag-io/middag-php-moodle/commit/027007f85e9a1d20a111c93abd84986c6db829a2))

## [1.0.2](https://github.com/middag-io/middag-php-moodle/compare/v1.0.1...v1.0.2) (2026-06-30)


### ci

* inline release-please workflow + pin next release to 1.0.2 ([72d25e2](https://github.com/middag-io/middag-php-moodle/commit/72d25e2ff8add2df5c40a079a3c6d5f978166eb2))


### Features

* **inertia:** Inertia v3 bootstrap, inertia_app entry, component-derived web base ([831f1e9](https://github.com/middag-io/middag-php-moodle/commit/831f1e9343c570a8a6161c75b92f633730f8a698))


### Bug Fixes

* **inertia:** use modern core\component class in componentWebBase ([3b4b270](https://github.com/middag-io/middag-php-moodle/commit/3b4b270d22c74b0302b0db8484710e1e21b0c84a))

## [1.0.1](https://github.com/middag-io/middag-php-moodle/compare/v1.0.0...v1.0.1) (2026-06-27)


### Features

* default Inertia to React module and promote Environment to [@api](https://github.com/api) ([3e1827e](https://github.com/middag-io/middag-php-moodle/commit/3e1827e7b72863c0fbcf85460c9d31a3f2e7b3fb))

## [1.0.0](https://github.com/middag-io/middag-php-moodle/compare/v0.5.0...v1.0.0) (2026-06-27)


### Bug Fixes

* **deps:** require middag-io/framework ^1.0 ([1830ab6](https://github.com/middag-io/middag-php-moodle/commit/1830ab6b54a3e4bbeeebc642f5242727335683a9))


### Miscellaneous Chores

* release 1.0.0 ([a993420](https://github.com/middag-io/middag-php-moodle/commit/a99342012a89264cb68e1650191e9c30fae3d6bf))

## [0.5.0](https://github.com/middag-io/middag-php-moodle/compare/v0.4.0...v0.5.0) (2026-06-26)


### Features

* **definition:** add capabilities to Service external-function definition ([489b8ab](https://github.com/middag-io/middag-php-moodle/commit/489b8ab1b32e910341f3c455706b1d295e67a048))

## [0.4.0](https://github.com/middag-io/middag-php-moodle/compare/v0.3.0...v0.4.0) (2026-06-26)


### Miscellaneous Chores

* initial public release ([c99f8b7](https://github.com/middag-io/middag-php-moodle/commit/c99f8b735618a0f23ecb70951211daea1c77fc72))

## [0.3.0](https://github.com/middag-io/middag-php-moodle/compare/v0.2.2...v0.3.0) (2026-06-06)


### Features

* **bus:** add send-only Messenger transport over Moodle adhoc queue ([779c445](https://github.com/middag-io/middag-php-moodle/commit/779c4457655aa00e1facbf53e43419a17a14ca3c))


### Bug Fixes

* **extensions:** resolve consumer extension discovery after kernel extraction ([baca071](https://github.com/middag-io/middag-php-moodle/commit/baca071c00fde806f2dcbbd5fd297c2d0f90c119))
* **http:** emit PSR-7 response from kernel + wrap controller urlGenerator ([7fa8d03](https://github.com/middag-io/middag-php-moodle/commit/7fa8d0312c63506d135c64257ce86bbc655258f7))
* **kernel:** build PSR-7 request from globals in Kernel::handle() ([4a3079f](https://github.com/middag-io/middag-php-moodle/commit/4a3079f3adb8b4692a7f0941808660afa1b40c40))
* **moodle-adapter:** OSS unblock - framework v0.11.0/ui v1.0 reconcile + local host contracts ([ff305b1](https://github.com/middag-io/middag-php-moodle/commit/ff305b14c327236f056ab4e520a13a4a46657105))
* **moodle-adapter:** reconcile framework v0.11 contract drift ([0d40734](https://github.com/middag-io/middag-php-moodle/commit/0d407342993a78fb014115791f29745b67d4bbe2))
* **routing:** return URL string from Router::generateUrl per RouterInterface ([f286283](https://github.com/middag-io/middag-php-moodle/commit/f286283f36d71403480e54e602e512e9d1555478))

## [0.2.2](https://github.com/middag-io/middag-php-moodle/compare/v0.2.1...v0.2.2) (2026-05-27)


### Bug Fixes

* **kernel:** scan default item/persistence layer + camelCase DI wiring ([ea0ca00](https://github.com/middag-io/middag-php-moodle/commit/ea0ca005f20edd91a006b97fa16ce45d0e3a3198))
* **kernel:** scan default item/persistence layer + camelCase DI wiring ([6c34151](https://github.com/middag-io/middag-php-moodle/commit/6c341510bcb529631005ff8af98b35e28d0f4b5c))

## [0.2.1](https://github.com/middag-io/middag-php-moodle/compare/v0.2.0...v0.2.1) (2026-05-27)


### Bug Fixes

* **kernel:** complete camelCase migration of facade/env/autoload call sites ([4065f2e](https://github.com/middag-io/middag-php-moodle/commit/4065f2e82e04085476f4e3597bcc429b0120641d))

## [0.2.0](https://github.com/middag-io/middag-php-moodle/compare/v0.1.1...v0.2.0) (2026-05-25)


### Features

* **admin:** SettingsTreeBuilder — encapsulate settings.php admin tree [B-069] ([1378d09](https://github.com/middag-io/middag-php-moodle/commit/1378d09ef9dcaacc49f77b1757334b3561ab81d3))
* **base:** add 2 missing Moodle-side abstract parents for plugin Base shims (B-044) ([1a37d52](https://github.com/middag-io/middag-php-moodle/commit/1a37d529ffa05c11216e600aef968698025e0804))
* **contract:** host ComplianceInterface (CC-08, B-005) ([97567b0](https://github.com/middag-io/middag-php-moodle/commit/97567b01c724e0ab51cc2bd1d04f257413af32eb))
* **contract:** host Conditions trio (Provider/Rule/Conditions) (B-006, PD-002 A) ([55015dd](https://github.com/middag-io/middag-php-moodle/commit/55015dd3ebc501c3dfdbebb7697449b2db455fb3))
* **contract:** MoodleControllerInterface + MoodleMiddagInterface bridges (B-007) ([a2b7b44](https://github.com/middag-io/middag-php-moodle/commit/a2b7b441e7b3784a1c611918e9f73460ee2ac316))
* **enum:** A2.F PermissionType lands in moodle adapter (D-012) — Middag\Moodle\Enum\PermissionType ([5dee382](https://github.com/middag-io/middag-php-moodle/commit/5dee382994d69cbe6c139d77a6a33dc7d69032d8))
* **extension:** bridge LicensedExtensionTrait and add MoodleLicenseCheckTask (B-025/B-026) ([080f96c](https://github.com/middag-io/middag-php-moodle/commit/080f96c433917e0905a5c322d0e4cc8a7f40a49f))
* **hook:** add AbstractExtendExtensions abstract parent (B-062) ([76d7412](https://github.com/middag-io/middag-php-moodle/commit/76d7412cb7367346f32a988e603eec167aac4b91))
* implement framework adapter contracts ([16f0ec5](https://github.com/middag-io/middag-php-moodle/commit/16f0ec518fddce3f59de2c2aebd00ea0737d20dc))
* **kernel:** A2.0.7 MoodleBootstrap — stub getProjectRoot/getOptions (D-024) ([895d6ce](https://github.com/middag-io/middag-php-moodle/commit/895d6cefb51e08ae3f5b044503eb7e01c27e060e))
* **licensing:** container wire for ADR-012 protected delivery ([20b7cba](https://github.com/middag-io/middag-php-moodle/commit/20b7cba6b1d42877b52afa97d768d876a41aeac8))
* **licensing:** Moodle adapter — manifest storage + refresh scheduled task ([f6da234](https://github.com/middag-io/middag-php-moodle/commit/f6da234dc4a332c0236756cf39c7259fe9f0ac2c))
* **logging:** A3.4.3 LogReaderService lands in moodle (D-040) ([6f03d37](https://github.com/middag-io/middag-php-moodle/commit/6f03d377d3a22941b66036b34a9d583c77886513))
* **logging:** wire framework LoggerFactory + drop FileLogger (PD-038) ([78c8a7d](https://github.com/middag-io/middag-php-moodle/commit/78c8a7dc81c8380aff05cdd6c486c93f42776408))
* **moodle:** AbstractHookCallbacks + AbstractMoodleObserver + Privacy Provider — B-070/B-071/B-063 ([2d365da](https://github.com/middag-io/middag-php-moodle/commit/2d365da1e5f3e5708a7e40ce7d5a129467f4775e))
* **moodle:** AbstractLicensedExtension for pro/custom distributions ([96eef6d](https://github.com/middag-io/middag-php-moodle/commit/96eef6de66fd4bcde81f12c81c704ee37941f563))
* **moodle:** add Kernel/Moodle/Widget/ (moved from framework) ([d5eb4fc](https://github.com/middag-io/middag-php-moodle/commit/d5eb4fca5f8a3daf4224e75861856d3ffb9d7c2c))
* **moodle:** C-aux2 ClockInterface binding in ContainerFactory (D-047) ([727cef7](https://github.com/middag-io/middag-php-moodle/commit/727cef7f371b315ddf8169736123feb30f787beb))
* **moodle:** MoodleHookfileLoader with 4 discovery sources ([b4bc9c1](https://github.com/middag-io/middag-php-moodle/commit/b4bc9c1b9262bda6005fe2c38b6761fccfe36e32))
* **moodle:** RemoteSupport + AntiTamper adapters per ADR-013/014 ([fd20689](https://github.com/middag-io/middag-php-moodle/commit/fd20689b4019d38b1305df0e63192e20003ff182))
* **moodle:** Statics generators ported from plugin build_statics_lib.php ([4b6da30](https://github.com/middag-io/middag-php-moodle/commit/4b6da30bca3b5ca5bb7a031d2571b2740e199876))
* **moodle:** wire RemoteSupport + AntiTamper licensing stacks (ADR-013/014) ([747cb3f](https://github.com/middag-io/middag-php-moodle/commit/747cb3fcab63fe3f0642963ede684f825720f2f6))
* **output:** add Renderer base and UsersTable + UsersFilterset (B-060) ([dadfe0a](https://github.com/middag-io/middag-php-moodle/commit/dadfe0af1b43f6120a6baa54a06367836ae53b61))
* **persistence:** MigrationOrchestrator + xmldb adapter + helpers [B-065] ([ab18f9a](https://github.com/middag-io/middag-php-moodle/commit/ab18f9ab35ec51e5e670b4e903c84bdf2d7b2587))
* **route:** stub MiddagProxy placeholder for Moodle 5.1+ Symfony bridge (B-015, ADR-208) ([d234223](https://github.com/middag-io/middag-php-moodle/commit/d2342231119a1b5da62cf41b513d36fd2eb09822))
* **support:** add Moodle static aggregator for all 41 supports (B-048) ([4d78ed7](https://github.com/middag-io/middag-php-moodle/commit/4d78ed7e66f1890a903607f01a3deb48172f0f46))
* **support:** host TaskDefinitionBuilder for Schedule → db/tasks.php (B-008) ([f3034f3](https://github.com/middag-io/middag-php-moodle/commit/f3034f39f87f886b0861a17fd092606d6c9dccfb))
* **task:** port Async/Outbox tasks to Middag\Moodle\Task [B-061] ([22ea09b](https://github.com/middag-io/middag-php-moodle/commit/22ea09bb3a7bca7f4b0d0b9689daf616c7cf9ee8))
* **transport:** add MoodleAdhocTaskTransport for JobBus (B-152) ([1e05ec4](https://github.com/middag-io/middag-php-moodle/commit/1e05ec4ce7e24707305ecd5c3b1c6a5868ce1675))
* **webservice:** AbstractExternal base class for plugin nominal external classes [B-075] ([16b4b89](https://github.com/middag-io/middag-php-moodle/commit/16b4b89108960d456b2418cb3f36875706276abd))


### Bug Fixes

* **check:** close all PHPStan errors — pdftk dep, Pdf interface, HttpKernel wiring ([4025b2f](https://github.com/middag-io/middag-php-moodle/commit/4025b2f96c812ad5de4de0ab9d4384271da83740))
* **di:** close BL-P0-MOODLE-DEAD-DI — rename 11 snake_case promoted props to camelCase ([04670c0](https://github.com/middag-io/middag-php-moodle/commit/04670c092185ea4066685c5a54e3b43c3d9d10a9))
* **di:** extend BL-P0-MOODLE-DEAD-DI sweep to 16 Rector-flagged files ([54013f0](https://github.com/middag-io/middag-php-moodle/commit/54013f093ddc3fe99c1e4cc12edeb8b1d09bdd58))
* **imports:** A2.B update imports to Middag\Core\* (ActivityTrackable, ImportRepository, TypeLoaderInterface) ([307cbf1](https://github.com/middag-io/middag-php-moodle/commit/307cbf1cc75c4c463ee72e63fa2e74367b77b0bf))
* **imports:** A2.C moodle — BootFailurePolicy: use core class where instantiated, LoaderFailurePolicyInterface where typed ([fccd0d9](https://github.com/middag-io/middag-php-moodle/commit/fccd0d9dbc014dd839ee6c190cc41946ba9d09ce))
* **imports:** A2.C update imports to Middag\Core\* (ExtensionGroup, ExtensionDistribution, ExtensionServiceInterface) ([a9bbbf9](https://github.com/middag-io/middag-php-moodle/commit/a9bbbf980973f5def6ad5071112bc0842b7b0121))
* **imports:** A2.E update imports to Middag\Core\* (MiddagInterface, Shortcodes, NavigationRegistry) ([0524a93](https://github.com/middag-io/middag-php-moodle/commit/0524a93e030b07953ba47310ae3f54d7eafaef1e))
* **imports:** A2.G moodle — QueryBuilder → MiddagItemQueryBuilder, PersistenceScope → Core\Shared\ValueObject ([5a89c6e](https://github.com/middag-io/middag-php-moodle/commit/5a89c6e4dc2e20ff1139ebe7c49e501377e911fa))
* **imports:** A3.7.2 update Bus contracts to Contract\Bus\* (framework D-045) ([673b5cb](https://github.com/middag-io/middag-php-moodle/commit/673b5cb7724eb4ea2d9f24a4ec57ba0fc0125937))
* **imports:** A3.7.3 update HTTP contracts to Contract\Http\* (framework D-045) ([b2ad781](https://github.com/middag-io/middag-php-moodle/commit/b2ad7810ac87c06df32d980a0be241412dd0f8f3))
* **imports:** A3.7.5 update Entity/Form contracts to Contract\Entity\* / Contract\Form\* (framework D-045) ([3f08fd0](https://github.com/middag-io/middag-php-moodle/commit/3f08fd0711dacb7371a0b0f3516062d599736db6))
* **imports:** A3.7.6 residual — FrameworkConfig namespace update (D-045) ([8a456a0](https://github.com/middag-io/middag-php-moodle/commit/8a456a09789a98113fc29b3f1a30c3ca7effa7df))
* **imports:** A3.7.6 update Core cross-cutting contracts to Contract\Core\* (framework D-045) ([e8112b5](https://github.com/middag-io/middag-php-moodle/commit/e8112b5405384fe33a2feb4695b332954ffd9876))
* **kernel:** A2.0.8 update LicenseInterface import → Middag\Licensing\Contract (D-021) ([127939e](https://github.com/middag-io/middag-php-moodle/commit/127939e918374a6cbdc78ea43a6f80986ef23258))
* **moodle:** align test fixture methodReturns keys with camelCase (A4 cascade) ([02a912e](https://github.com/middag-io/middag-php-moodle/commit/02a912e06279003dfcd8be6be0a6e1f6c2748927))
* **moodle:** drop inexistent &lt;item&gt; generic from ItemService PHPDoc ([4085d32](https://github.com/middag-io/middag-php-moodle/commit/4085d32620851ba14c416e4e1027756e81805d02))
* **moodle:** LSP-compliant set_require_capabilities + core\url stub ([c887aa5](https://github.com/middag-io/middag-php-moodle/commit/c887aa502e1722a345dc0b278800ea500f49b3fa))
* **moodle:** rename is_compatible callers in StaticsCollector (A4 cascade) ([ccd4b5d](https://github.com/middag-io/middag-php-moodle/commit/ccd4b5dd981a621d3023fb5c8590314a260277a5))
* **moodle:** rename method strings in StaticsCollector target map (A4 cascade) ([c659c88](https://github.com/middag-io/middag-php-moodle/commit/c659c88ea263e563a0c644c24b10b19e4279299f))
* **moodle:** rename remaining get_name() call sites in StaticsCollector (A4 cascade) ([3e31e36](https://github.com/middag-io/middag-php-moodle/commit/3e31e368b47b0a0a8442f832cb2c200c173d9021))
* **moodle:** rename remaining get_name() test fixture calls (A4 cascade) ([62bd4b3](https://github.com/middag-io/middag-php-moodle/commit/62bd4b38f3f164919974af07f64a734e4e1f66f0))
* pass --config=.php-rector.php so rector picks up the project config ([b1c671d](https://github.com/middag-io/middag-php-moodle/commit/b1c671d506b3a76d680873269f7eec5441bf891c))
* **pdf:** A2.A.1 TcpdfAdapter — update import to Middag\Core\Contract\PdfAdapterInterface (D-002) ([ee74031](https://github.com/middag-io/middag-php-moodle/commit/ee7403100917cbfb143d549587c427420457c1a9))
* **persistence:** A2.B.6 MigrationOrchestrator — remove FrameworkRunner, use CoreRunner::make_from_platform ([e4de7ad](https://github.com/middag-io/middag-php-moodle/commit/e4de7adf5e6229bbf85f82f342810fdae25bb76a))
* **query:** A2.G moodle — AbstractTableRepository use MiddagItemQueryBuilder, update phpstan baseline AuditScope namespace ([818ff99](https://github.com/middag-io/middag-php-moodle/commit/818ff99b008a4256932246d58ddfd407bfbddda3))
* **service:** A2.0 type narrow — MoodleExtensionInterface in hydrate/settings-tree ([38d8dc6](https://github.com/middag-io/middag-php-moodle/commit/38d8dc62f0e236f5eb2c053214704327328afb98))
* **service:** restore LicenseManager + LicenseService accidentally deleted in B-044 commit ([c718ac3](https://github.com/middag-io/middag-php-moodle/commit/c718ac3370c312f54725abd59984601479ad4357))
* **test:** add bootstrap with Moodle stubs and framework interface stubs ([b059b7c](https://github.com/middag-io/middag-php-moodle/commit/b059b7c80e34071c9b41e4dd30945a7d87c9ae29))

## [0.1.1](https://github.com/middag-io/middag-php-moodle/compare/v0.1.0...v0.1.1) (2026-05-13)


### Bug Fixes

* use semver constraints for internal deps ([d1c43ff](https://github.com/middag-io/middag-php-moodle/commit/d1c43ffacba715a64deb97cfdeba701b89aaf5b4))
