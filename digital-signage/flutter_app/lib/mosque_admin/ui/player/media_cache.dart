import 'dart:io';
import 'package:flutter_cache_manager/flutter_cache_manager.dart';

/// On-device media store for signage playback.
///
/// Images go through the same cache CachedNetworkImage reads from, so a
/// prefetched image shows instantly and offline. Videos get their own long-
/// lived store (a year, up to 300 files) and play from the local file.
/// Files are keyed by URL: a file is only downloaded again when its URL
/// changes (the server gives every upload a new name).
class SignageMediaCache {
  SignageMediaCache._();
  static final instance = SignageMediaCache._();

  final CacheManager videos = CacheManager(Config(
    'signage_videos',
    stalePeriod: const Duration(days: 365),
    maxNrOfCacheObjects: 300,
  ));

  final Map<String, Future<void>> _inFlight = {};

  /// The local copy of [url], if it has been downloaded before.
  Future<File?> cachedVideo(String url) async {
    try {
      final info = await videos.getFileFromCache(url);
      return info?.file;
    } catch (_) {
      return null;
    }
  }

  /// Downloads anything not yet on the device. Safe to call on every sync:
  /// files already stored are skipped, and failures are retried next time.
  Future<int> prefetch({Iterable<String> images = const [], Iterable<String> videoUrls = const []}) async {
    var stored = 0;
    Future<void> one(BaseCacheManager m, String url) {
      if (url.isEmpty) return Future.value();
      return _inFlight.putIfAbsent(url, () async {
        try {
          final have = await m.getFileFromCache(url);
          if (have == null) await m.downloadFile(url);
          stored++;
        } catch (_) {
          // Offline or a missing file: keep what we have.
        } finally {
          _inFlight.remove(url);
        }
      });
    }

    // A few at a time so a big playlist doesn't starve the playing video.
    final jobs = <Future<void> Function()>[
      for (final u in images.toSet()) () => one(DefaultCacheManager(), u),
      for (final u in videoUrls.toSet()) () => one(videos, u),
    ];
    for (var i = 0; i < jobs.length; i += 3) {
      await Future.wait(jobs.skip(i).take(3).map((j) => j()));
    }
    return stored;
  }
}
