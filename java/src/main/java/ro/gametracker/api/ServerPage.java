package ro.gametracker.api;

import com.google.gson.annotations.SerializedName;
import java.util.List;

public record ServerPage(
        @SerializedName("data") List<Server> servers,
        @SerializedName("current_page") int page,
        @SerializedName("last_page") int lastPage,
        int total) {
}
