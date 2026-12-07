import '../core/api_client.dart';
import '../models/listing.dart';

class CategoryService {
  final ApiClient api;
  CategoryService(this.api);

  Future<List<GrandCategory>> grandCategories() => api.getList('categories/grand.php', GrandCategory.fromJson);

  Future<List<ListingCategory>> categories(int grandCategoryId) =>
      api.getList('categories/list.php', ListingCategory.fromJson, query: {'grand_category_id': grandCategoryId});
}
