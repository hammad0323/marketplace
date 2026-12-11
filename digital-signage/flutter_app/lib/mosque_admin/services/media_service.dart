import '../core/api_client.dart';
import '../models/venue_models.dart';

class MediaService {
  final DisplayApiClient api;
  MediaService(this.api);

  Future<List<MediaItem>> list({String? fileType}) async {
    final data = await api.get('media.php', query: fileType != null ? {'file_type': fileType} : null);
    return (data['media'] as List).map((r) => MediaItem.fromJson(r)).toList();
  }

  Future<MediaItem> upload(String filePath) async {
    final data = await api.postMultipart('upload_media.php', filePath: filePath);
    return MediaItem(id: data['id'], fileType: data['file_type'], url: data['url'], width: data['width'], height: data['height']);
  }

  Future<void> delete(int id) async {
    await api.post('delete_media.php', body: {'id': id});
  }
}
