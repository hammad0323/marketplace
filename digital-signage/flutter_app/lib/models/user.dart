class AppUser {
  final int userId;
  final String username;
  final String name;
  final String email;
  final String? phoneNumber;
  final String accountType; // community | mosque | organization
  final int? venueId;
  final String? profileImage;

  AppUser({
    required this.userId,
    required this.username,
    required this.name,
    required this.email,
    this.phoneNumber,
    required this.accountType,
    this.venueId,
    this.profileImage,
  });

  factory AppUser.fromJson(Map<String, dynamic> json) => AppUser(
        userId: json['user_id'],
        username: json['username'] ?? '',
        name: json['name'] ?? '',
        email: json['email'] ?? '',
        phoneNumber: json['phone_number'],
        accountType: json['account_type'] ?? 'community',
        venueId: json['venue_id'],
        profileImage: json['profile_image'],
      );

  Map<String, dynamic> toJson() => {
        'user_id': userId,
        'username': username,
        'name': name,
        'email': email,
        'phone_number': phoneNumber,
        'account_type': accountType,
        'venue_id': venueId,
        'profile_image': profileImage,
      };
}

class NotificationPreferences {
  final bool events, programs, services, mosqueUpdates, prayers, jummah, announcements;

  NotificationPreferences({
    this.events = true,
    this.programs = true,
    this.services = true,
    this.mosqueUpdates = true,
    this.prayers = true,
    this.jummah = true,
    this.announcements = true,
  });

  factory NotificationPreferences.fromJson(Map<String, dynamic> json) => NotificationPreferences(
        events: json['events'] ?? true,
        programs: json['programs'] ?? true,
        services: json['services'] ?? true,
        mosqueUpdates: json['mosque_updates'] ?? true,
        prayers: json['prayers'] ?? true,
        jummah: json['jummah'] ?? true,
        announcements: json['announcements'] ?? true,
      );
}

class AppNotification {
  final int id;
  final String type;
  final String title;
  final String body;
  final bool isRead;
  final String createdAt;
  final int? mosqueVenueId;
  final String? mosqueName;
  final String? mosqueImage;

  AppNotification({
    required this.id,
    required this.type,
    required this.title,
    required this.body,
    required this.isRead,
    required this.createdAt,
    this.mosqueVenueId,
    this.mosqueName,
    this.mosqueImage,
  });

  factory AppNotification.fromJson(Map<String, dynamic> json) {
    final mosque = json['mosque'] as Map?;
    return AppNotification(
      id: json['id'],
      type: json['type'] ?? '',
      title: json['title'] ?? '',
      body: json['body'] ?? '',
      isRead: json['is_read'] ?? false,
      createdAt: json['created_at'] ?? '',
      mosqueVenueId: mosque?['venue_id'],
      mosqueName: mosque?['name'],
      mosqueImage: mosque?['profile_image'],
    );
  }
}
